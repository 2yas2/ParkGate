#!/usr/bin/env python3
"""
Tests automatiques du serveur Java de la SAÉ Parking (protocole du rapport V5, partie 7).

Le script joue le rôle d'une borne : il se connecte au serveur sur le port 5000,
envoie des commandes et compare chaque réponse à celle attendue.
Il ne regarde jamais ton code Java : seulement ce qui passe sur le réseau
(et, à partir de l'exercice 4, le contenu de la base).

UTILISATION (le serveur Java doit tourner) :
    python3 test_serveur.py 3          -> exercices 1 à 3 (on revérifie toujours les précédents)
    python3 test_serveur.py 3 --seul   -> uniquement l'exercice 3
    python3 test_serveur.py 3 -v       -> affiche aussi le détail des tests réussis

EXERCICES :
    1  serveur multi-thread, BYE, commande inconnue
    2  découpage des messages (Messages + ProtocoleException)
    3  ParkingBD + BORNE (identification, sens, borne_non_identifiee, commande_refusee)
    4  ENTREE avec la base (OUVRE / REFUS / deja_present / complet + accès concurrents)
    5  SORTIE avec la base (sortie, incidents "sortie sans entree" et "plaque illisible")
    6  PLACES et INCIDENT
    7  scénarios complets du rapport (cas 1 à 5, avec les numéros d'incident 57 et 58)

À partir de l'exercice 4, le script RECRÉE la base avant chaque groupe de tests
(01_schema.sql puis 02_donnees.sql). Tes données de test seront donc effacées.
Les résultats attendus dépendent de la date du jour : ils sont valables
jusqu'au 14/01/2027 (fin de l'abonnement de AB-123-CD).
"""

import socket
import subprocess
import sys
import threading
import time
from pathlib import Path

# ---------------------------------------------------------------- configuration
HOTE = "localhost"
PORT = 5000
DELAI = 3.0  # secondes d'attente maximum pour une réponse

# Dossier qui contient 01_schema.sql et 02_donnees.sql (par défaut : ../bd à côté de ce script)
DOSSIER_BD = Path(__file__).resolve().parent.parent / "bd"
# Commande psql pour joindre ta base (adapte l'utilisateur si besoin)
PSQL = ["psql", "-h", "localhost", "-U", "yas", "-d", "parking", "-X", "-q", "-t", "-A"]

# ---------------------------------------------------------------- affichage
VERT, ROUGE, JAUNE, GRIS, GRAS, FIN = "\033[32m", "\033[31m", "\033[33m", "\033[90m", "\033[1m", "\033[0m"
if not sys.stdout.isatty():
    VERT = ROUGE = JAUNE = GRIS = GRAS = FIN = ""

VERBEUX = "-v" in sys.argv
NIVEAU = 1  # exercice demandé, fixé dans main()


class Echec(Exception):
    """Un test qui ne donne pas le résultat attendu."""


# ---------------------------------------------------------------- client borne
class Borne:
    """Une connexion TCP vers le serveur, comme une vraie borne."""

    def __init__(self):
        self.journal = []
        try:
            self.sock = socket.create_connection((HOTE, PORT), timeout=DELAI)
        except OSError as e:
            raise Echec(f"connexion impossible au port {PORT} ({e}). Le serveur tourne-t-il ?")
        self.sock.settimeout(DELAI)
        self.fichier = self.sock.makefile("rb")

    def envoyer(self, ligne):
        self.journal.append(f"> {ligne!r}")
        try:
            self.sock.sendall((ligne + "\n").encode("utf-8"))
        except OSError as e:
            raise Echec(f"envoi impossible : la connexion est fermée ({e})")

    def lire(self):
        try:
            brut = self.fichier.readline()
        except socket.timeout:
            self.journal.append("  (aucune réponse)")
            raise Echec(f"aucune réponse en {DELAI:.0f} s (serveur bloqué, ou réponse sans retour à la ligne ?)")
        except OSError as e:
            raise Echec(f"connexion coupée par le serveur ({e})")
        if brut == b"":
            self.journal.append("  (connexion fermée)")
            raise Echec("le serveur a fermé la connexion au lieu de répondre")
        rep = brut.decode("utf-8", "replace").rstrip("\r\n")
        self.journal.append(f"  {rep!r}")
        return rep

    def echange(self, ligne, attendu):
        """Envoie une ligne et vérifie la réponse. attendu : texte exact, ou fonction(rep) -> bool."""
        self.envoyer(ligne)
        rep = self.lire()
        ok = attendu(rep) if callable(attendu) else rep == attendu
        if not ok:
            desc = getattr(attendu, "desc", attendu)
            raise Echec(f"pour {ligne!r} : reçu {rep!r}, attendu {desc!r}")
        return rep

    def doit_etre_fermee(self):
        """Après BYE, le serveur doit fermer la connexion."""
        try:
            brut = self.fichier.readline()
        except socket.timeout:
            raise Echec("après BYE / OK, le serveur n'a pas fermé la connexion")
        except OSError:
            return
        if brut != b"":
            raise Echec(f"après BYE / OK, le serveur a encore envoyé {brut!r}")

    def identifier(self, id_borne):
        sens = "E" if id_borne.startswith("ENTREE") else "S"
        self.echange(f"BORNE id={id_borne}", f"OK sens={sens}")

    def fermer(self):
        try:
            self.sock.close()
        except OSError:
            pass


def motif(m):
    return f"ERR motif={m}"


def commence_par(prefixe):
    f = lambda rep: rep.startswith(prefixe)
    f.desc = prefixe + "…"
    return f


def ouvre_incident(rep):
    morceaux = rep.split(" ")
    return (len(morceaux) == 2 and morceaux[0] == "OUVRE"
            and morceaux[1].startswith("incident=") and morceaux[1][9:].isdigit())


ouvre_incident.desc = "OUVRE incident=<numéro>"


def ok_incident(rep):
    morceaux = rep.split(" ")
    return (len(morceaux) == 2 and morceaux[0] == "OK"
            and morceaux[1].startswith("incident=") and morceaux[1][9:].isdigit())


ok_incident.desc = "OK incident=<numéro>"


def numero(rep):
    return int(rep.split("incident=")[1])


def session(echanges, identification="auto", bye=True):
    """
    Joue une session complète.
    echanges : liste de (ligne envoyée, réponse attendue)
    identification : "auto" -> envoie BORNE id=ENTREE-1 d'abord si l'exercice 3 est atteint
                     None   -> pas d'identification
                     "ENTREE-1", "SORTIE-1"… -> cette borne
    """
    b = Borne()
    try:
        if identification == "auto":
            identification = "ENTREE-1" if NIVEAU >= 3 else None
        if identification:
            b.identifier(identification)
        resultats = [b.echange(l, a) for l, a in echanges]
        if bye:
            b.echange("BYE", "OK")
            b.doit_etre_fermee()
        return resultats
    except Echec as e:
        e.journal = b.journal
        raise
    finally:
        b.fermer()


# ---------------------------------------------------------------- base de données
def sql(requete):
    try:
        r = subprocess.run(PSQL + ["-c", requete], capture_output=True, text=True, timeout=15)
    except FileNotFoundError:
        raise Echec("psql introuvable : installe le client PostgreSQL (paquet postgresql)")
    except subprocess.TimeoutExpired:
        raise Echec("psql bloqué : une session Java garde sans doute une transaction ouverte (commit/rollback oublié ?)")
    if r.returncode != 0:
        raise Echec(f"erreur psql : {r.stderr.strip()}")
    return r.stdout.strip()


def sql_int(requete):
    return int(sql(requete))


def reinitialiser_base():
    schema, donnees = DOSSIER_BD / "01_schema.sql", DOSSIER_BD / "02_donnees.sql"
    for f in (schema, donnees):
        if not f.exists():
            raise Echec(f"fichier introuvable : {f} (modifie DOSSIER_BD en haut du script)")
    try:
        r = subprocess.run(PSQL + ["-v", "ON_ERROR_STOP=1", "-f", str(schema), "-f", str(donnees)],
                           capture_output=True, text=True, timeout=20)
    except FileNotFoundError:
        raise Echec("psql introuvable : installe le client PostgreSQL (paquet postgresql)")
    except subprocess.TimeoutExpired:
        raise Echec("réinitialisation bloquée : une session Java garde une transaction ouverte "
                    "(commit/rollback oublié ?) ou une connexion n'est jamais fermée")
    if r.returncode != 0:
        raise Echec(f"réinitialisation de la base impossible : {r.stderr.strip()}")


def en_cours(immat=None):
    cond = f"AND immatriculation = '{immat}'" if immat else ""
    return sql_int(f"SELECT COUNT(*) FROM Stationnement WHERE dateHeureSortie IS NULL {cond}")


def verifier(condition, message):
    if not condition:
        raise Echec(message)


# ---------------------------------------------------------------- enregistrement des tests
TESTS = {}  # exercice -> liste de (nom, fonction)


def test(exercice, nom):
    def deco(f):
        TESTS.setdefault(exercice, []).append((nom, f))
        return f
    return deco


# ================================================================ EXERCICE 1
@test(1, "connexion acceptée sur le port 5000")
def _():
    Borne().fermer()


@test(1, "BYE -> OK, puis le serveur ferme la connexion")
def _():
    session([], identification=None)


@test(1, "commande inconnue -> ERR motif=commande_inconnue")
def _():
    session([("TOTO", motif("commande_inconnue"))])


@test(1, "la session continue après une erreur (3 erreurs puis BYE)")
def _():
    session([("TOTO", motif("commande_inconnue")),
             ("TITI", motif("commande_inconnue")),
             ("TUTU", motif("commande_inconnue"))])


@test(1, "une seule réponse par ligne (pas de ligne en trop)")
def _():
    # si le serveur envoyait 2 lignes pour TOTO, la 2e arriverait à la place de la réponse à BYE
    session([("TOTO", motif("commande_inconnue")), ("TOTO", motif("commande_inconnue"))])


@test(1, "deux bornes en même temps (la 2e est servie pendant que la 1re reste connectée)")
def _():
    a = Borne()
    try:
        session([], identification=None)  # B fait BYE pendant que A est connectée
        a.echange("BYE", "OK")
        a.doit_etre_fermee()
    finally:
        a.fermer()


@test(1, "coupure brutale d'une borne (sans BYE) : le serveur continue")
def _():
    a = Borne()
    a.fermer()
    a = Borne()
    a.sock.sendall(b"TO")  # ligne coupée en plein milieu
    a.fermer()
    time.sleep(0.3)
    session([], identification=None)


@test(1, "coupure brutale après une commande : le serveur continue")
def _():
    a = Borne()
    a.echange("TOTO", motif("commande_inconnue"))
    a.fermer()
    time.sleep(0.3)
    session([], identification=None)


@test(1, "20 bornes connectées en même temps")
def _():
    bornes = [Borne() for _ in range(20)]
    try:
        for b in bornes:
            b.echange("BYE", "OK")
    finally:
        for b in bornes:
            b.fermer()


# ================================================================ EXERCICE 2
def t_syntaxe(ligne, attendu, nom=None):
    @test(2, nom or f"{ligne!r} -> {attendu}")
    def _():
        session([(ligne, attendu)])


t_syntaxe("", motif("syntaxe"), "ligne vide -> syntaxe")
t_syntaxe(" ", motif("syntaxe"), "un seul espace -> syntaxe")
t_syntaxe(" BYE", motif("syntaxe"), "espace au début (' BYE') -> syntaxe")
t_syntaxe("BYE ", motif("syntaxe"), "espace à la fin ('BYE ') -> syntaxe")
t_syntaxe("BYE    ", motif("syntaxe"), "plusieurs espaces à la fin -> syntaxe")
t_syntaxe("BYE immat=AB-123-CD", motif("syntaxe"), "BYE avec un paramètre -> syntaxe")
t_syntaxe("bye", motif("commande_inconnue"), "'bye' en minuscules -> commande_inconnue")
t_syntaxe("Bye", motif("commande_inconnue"))
t_syntaxe("null", motif("commande_inconnue"), "le texte 'null' -> commande_inconnue")
t_syntaxe("ENTREE", motif("syntaxe"), "ENTREE sans paramètre -> syntaxe")
t_syntaxe("ENTREE immat=", motif("syntaxe"), "valeur vide 'immat=' -> syntaxe")
t_syntaxe("ENTREE =AB-123-CD", motif("syntaxe"), "clé vide '=AB-123-CD' -> syntaxe")
t_syntaxe("ENTREE =", motif("syntaxe"), "'=' tout seul -> syntaxe")
t_syntaxe("ENTREE AB-123-CD", motif("syntaxe"), "paramètre sans '=' -> syntaxe")
t_syntaxe("ENTREE toto=AB-123-CD", motif("syntaxe"), "mauvaise clé (toto au lieu de immat) -> syntaxe")
t_syntaxe("ENTREE IMMAT=AB-123-CD", motif("syntaxe"), "clé en majuscules (IMMAT) -> syntaxe")
t_syntaxe("ENTREE immat=AB-123-CD immat=CD-222-EF", motif("syntaxe"), "paramètre répété -> syntaxe")
t_syntaxe("ENTREE immat=AB-123-CD toto=1", motif("syntaxe"), "paramètre en trop -> syntaxe")
t_syntaxe("ENTREE  immat=AB-123-CD", motif("syntaxe"), "deux espaces au milieu -> syntaxe")
t_syntaxe("ENTREE immat=AB-123-CD ", motif("syntaxe"), "espace après le paramètre -> syntaxe")

for plaque, pourquoi in [
    ("AB-000-CD", "000 interdit"),
    ("SS-123-CD", "SS interdit au début"),
    ("WW-123-CD", "WW interdit au début"),
    ("AB-123-SS", "SS interdit à la fin"),
    ("AI-123-CD", "lettre I interdite"),
    ("AO-123-CD", "lettre O interdite"),
    ("AB-123-CU", "lettre U interdite"),
    ("ab-123-cd", "minuscules"),
    ("AB123CD", "sans tirets"),
    ("AB-12-CD", "2 chiffres"),
    ("AB-1234-CD", "4 chiffres"),
    ("A-123-CD", "1 seule lettre au début"),
    ("ABC-123-CD", "3 lettres au début"),
    ("AB-123-CDE", "3 lettres à la fin"),
    ("XAB-123-CD", "caractère en trop devant"),
    ("AB-123-CD-", "caractère en trop derrière"),
]:
    t_syntaxe(f"ENTREE immat={plaque}", motif("plaque_invalide"), f"plaque {plaque} ({pourquoi}) -> plaque_invalide")


@test(2, "après plusieurs erreurs, la session répond toujours")
def _():
    session([("", motif("syntaxe")),
             ("ENTREE immat=AB-000-CD", motif("plaque_invalide")),
             ("TOTO", motif("commande_inconnue")),
             ("ENTREE", motif("syntaxe"))])


def t_plaque_valide(plaque, pourquoi):
    @test(2, f"plaque valide {plaque} ({pourquoi}) -> OK  [avant l'exercice 4]")
    def _():
        if NIVEAU >= 4:
            return "ignoré"  # à partir de l'exercice 4, ENTREE répond OUVRE/REFUS (testé plus loin)
        session([(f"ENTREE immat={plaque}", "OK")])


t_plaque_valide("AB-123-CD", "classique")
t_plaque_valide("WA-001-ZZ", "W seul autorisé, 001 autorisé")
t_plaque_valide("SA-999-AB", "S seul autorisé")
t_plaque_valide("AA-100-SA", "S au début du dernier bloc autorisé")


# ================================================================ EXERCICE 3
def t_borne(ligne, attendu, nom):
    @test(3, nom)
    def _():
        session([(ligne, attendu)], identification=None)


t_borne("BORNE id=ENTREE-1", "OK sens=E", "BORNE id=ENTREE-1 -> OK sens=E")
t_borne("BORNE id=ENTREE-2", "OK sens=E", "BORNE id=ENTREE-2 -> OK sens=E")
t_borne("BORNE id=SORTIE-1", "OK sens=S", "BORNE id=SORTIE-1 -> OK sens=S")
t_borne("BORNE id=SORTIE-2", "OK sens=S", "BORNE id=SORTIE-2 -> OK sens=S")
t_borne("BORNE id=TOTO", motif("borne_inconnue"), "borne inexistante -> borne_inconnue")
t_borne("BORNE id=entree-1", motif("borne_inconnue"), "id en minuscules -> borne_inconnue")
t_borne("BORNE id=ENTREE_1", motif("borne_inconnue"), "id ENTREE_1 -> borne_inconnue (piège du LIKE : _ = joker)")
t_borne("BORNE id=ENTREE%", motif("borne_inconnue"), "id ENTREE% -> borne_inconnue (piège du LIKE : % = joker)")
t_borne("BORNE id='OR'1'='1", motif("borne_inconnue"), "tentative d'injection SQL -> borne_inconnue")
t_borne("BORNE", motif("syntaxe"), "BORNE sans paramètre -> syntaxe")
t_borne("BORNE id=", motif("syntaxe"), "BORNE id= (vide) -> syntaxe")
t_borne("BORNE toto=ENTREE-1", motif("syntaxe"), "BORNE avec une mauvaise clé -> syntaxe")
t_borne("BORNE id=ENTREE-1 sens=E", motif("syntaxe"), "BORNE avec un paramètre en trop -> syntaxe")
t_borne("BORNE id=ENTREE-1 id=ENTREE-2", motif("syntaxe"), "BORNE avec id répété -> syntaxe")


@test(3, "ENTREE avant BORNE -> borne_non_identifiee")
def _():
    session([("ENTREE immat=AB-123-CD", motif("borne_non_identifiee"))], identification=None)


@test(3, "BYE sans BORNE -> OK (BYE est accepté même non identifié)")
def _():
    session([], identification=None)


@test(3, "borne inconnue, puis ENTREE -> borne_non_identifiee (l'échec n'identifie pas)")
def _():
    session([("BORNE id=TOTO", motif("borne_inconnue")),
             ("ENTREE immat=AB-123-CD", motif("borne_non_identifiee"))], identification=None)


@test(3, "borne de sortie qui envoie ENTREE -> commande_refusee")
def _():
    session([("ENTREE immat=AB-123-CD", motif("commande_refusee"))], identification="SORTIE-1")


@test(3, "borne d'entrée : ENTREE avec une plaque invalide -> plaque_invalide")
def _():
    session([("ENTREE immat=AB-000-CD", motif("plaque_invalide"))], identification="ENTREE-2")


@test(3, "chaque session a son propre sens (pas de variable partagée entre bornes)")
def _():
    a = Borne()
    try:
        a.identifier("ENTREE-1")
        # une 2e borne non identifiée ne doit pas profiter de l'identification de la 1re
        session([("ENTREE immat=AB-000-CD", motif("borne_non_identifiee"))], identification=None)
        # et une borne de sortie ne doit pas changer le sens de la 1re
        s = Borne()
        try:
            s.identifier("SORTIE-1")
            a.echange("ENTREE immat=AB-000-CD", motif("plaque_invalide"))
        finally:
            s.fermer()
        a.echange("BYE", "OK")
    finally:
        a.fermer()


@test(3, "une borne identifiée qui se déconnecte brutalement ne bloque rien")
def _():
    a = Borne()
    a.identifier("ENTREE-1")
    a.fermer()
    time.sleep(0.3)
    session([("BORNE id=SORTIE-2", "OK sens=S")], identification=None)


# ================================================================ EXERCICE 4
def avec_base_neuve(exercice, nom):
    """Décorateur : la base est recréée avant le test."""
    def deco(f):
        def g():
            reinitialiser_base()
            return f()
        TESTS.setdefault(exercice, []).append((nom, g))
        return f
    return deco


def entree(plaque, attendu, borne="ENTREE-1"):
    return session([(f"ENTREE immat={plaque}", attendu)], identification=borne)[0]


@avec_base_neuve(4, "abonné valide (AB-123-CD) -> OUVRE, et le stationnement est créé en base")
def _():
    verifier(en_cours("AB-123-CD") == 0, "état initial inattendu")
    entree("AB-123-CD", "OUVRE")
    verifier(en_cours("AB-123-CD") == 1, "OUVRE reçu, mais aucun stationnement en cours pour AB-123-CD dans la base")
    verifier(en_cours() == 7, f"il devrait y avoir 7 stationnements en cours, il y en a {en_cours()}")


@avec_base_neuve(4, "même plaque deux fois -> OUVRE puis ERR motif=deja_present")
def _():
    entree("AB-123-CD", "OUVRE")
    entree("AB-123-CD", motif("deja_present"))
    verifier(en_cours("AB-123-CD") == 1, "la 2e entrée a créé un stationnement en double")


@avec_base_neuve(4, "véhicule déjà dans le parking (VW-987-XY) -> deja_present")
def _():
    entree("VW-987-XY", motif("deja_present"))
    verifier(en_cours() == 6, "un stationnement a été créé alors que la réponse est une erreur")


@avec_base_neuve(4, "plaque inconnue (EF-456-GH) -> REFUS motif=non_abonne, rien en base")
def _():
    entree("EF-456-GH", "REFUS motif=non_abonne")
    verifier(en_cours() == 6, "un stationnement a été créé pour un non-abonné")


@avec_base_neuve(4, "abonnement au statut 'expire' (JK-789-LM) -> REFUS motif=abonnement_expire")
def _():
    entree("JK-789-LM", "REFUS motif=abonnement_expire")
    verifier(en_cours() == 6, "un stationnement a été créé alors que l'accès est refusé")


@avec_base_neuve(4, "abonnement résilié (ZA-111-BC) -> REFUS motif=abonnement_expire")
def _():
    entree("ZA-111-BC", "REFUS motif=abonnement_expire")


@avec_base_neuve(4, "statut 'actif' mais date de fin dépassée (NP-321-QR) -> abonnement_expire")
def _():
    # vérifie que la requête compare bien les dates, pas seulement le statut
    entree("NP-321-QR", "REFUS motif=abonnement_expire")


@avec_base_neuve(4, "date de fin dépassée, 2 véhicules (KL-012-MN) -> abonnement_expire")
def _():
    entree("KL-012-MN", "REFUS motif=abonnement_expire")


@avec_base_neuve(4, "un ancien abonnement expiré + un valide (VW-987-XY sorti) -> OUVRE")
def _():
    sql("UPDATE Stationnement SET dateHeureSortie = now() WHERE immatriculation = 'VW-987-XY' AND dateHeureSortie IS NULL")
    entree("VW-987-XY", "OUVRE")


@avec_base_neuve(4, "plusieurs véhicules d'un même abonnement (CD-333-EF puis CD-444-EF) -> OUVRE, OUVRE")
def _():
    entree("CD-333-EF", "OUVRE")
    entree("CD-444-EF", "OUVRE", borne="ENTREE-2")
    verifier(en_cours() == 8, f"il devrait y avoir 8 stationnements en cours, il y en a {en_cours()}")


@avec_base_neuve(4, "plusieurs entrées dans la même session")
def _():
    session([("ENTREE immat=AB-123-CD", "OUVRE"),
             ("ENTREE immat=EF-456-GH", "REFUS motif=non_abonne"),
             ("ENTREE immat=AB-456-CD", "OUVRE"),
             ("ENTREE immat=AB-123-CD", motif("deja_present"))], identification="ENTREE-2")
    verifier(en_cours() == 8, f"il devrait y avoir 8 stationnements en cours, il y en a {en_cours()}")


@avec_base_neuve(4, "parking complet -> REFUS motif=complet, rien en base")
def _():
    sql("UPDATE Parking SET nbPlacesTotal = 6 WHERE idParking = 1")  # 6 véhicules déjà présents
    entree("PQ-777-RS", "REFUS motif=complet")
    verifier(en_cours() == 6, "un stationnement a été créé alors que le parking est complet")


@avec_base_neuve(4, "dernière place : la 1re voiture entre, la 2e est refusée")
def _():
    sql("UPDATE Parking SET nbPlacesTotal = 7 WHERE idParking = 1")
    entree("PQ-777-RS", "OUVRE")
    entree("AB-123-CD", "REFUS motif=complet")


@avec_base_neuve(4, "plaque invalide -> ERR motif=plaque_invalide (jamais OUVRE)")
def _():
    entree("AB-12-CD", motif("plaque_invalide"))
    verifier(en_cours() == 6, "un stationnement a été créé pour une plaque invalide")


@avec_base_neuve(4, "CONCURRENCE : 5 voitures pour 1 seule place, en même temps -> exactement 1 OUVRE (x10)")
def _():
    plaques = ["AB-123-CD", "AB-456-CD", "CD-333-EF", "CD-444-EF", "PQ-777-RS"]
    for essai in range(10):
        reinitialiser_base()
        sql("UPDATE Parking SET nbPlacesTotal = 7 WHERE idParking = 1")
        bornes = []
        try:
            for i, p in enumerate(plaques):
                b = Borne()
                b.identifier("ENTREE-1" if i % 2 == 0 else "ENTREE-2")
                bornes.append(b)
            depart = threading.Barrier(len(bornes))
            reponses = [None] * len(bornes)

            def jouer(i):
                depart.wait()
                try:
                    bornes[i].envoyer(f"ENTREE immat={plaques[i]}")
                    reponses[i] = bornes[i].lire()
                except Echec as e:
                    reponses[i] = f"(erreur : {e})"

            fils = [threading.Thread(target=jouer, args=(i,)) for i in range(len(bornes))]
            for f in fils:
                f.start()
            for f in fils:
                f.join()
        finally:
            for b in bornes:
                b.fermer()
        nb_ouvre = reponses.count("OUVRE")
        nb_complet = reponses.count("REFUS motif=complet")
        if nb_ouvre != 1 or nb_complet != 4 or en_cours() != 7:
            raise Echec(f"essai {essai + 1} : réponses {reponses}, {en_cours()} stationnements en cours "
                        f"(attendu : 1 OUVRE, 4 REFUS motif=complet, 7 en cours). "
                        f"La vérification de capacité n'est pas protégée (transaction + SELECT … FOR UPDATE).")


@avec_base_neuve(4, "une borne d'entrée ne peut pas faire SORTIE -> commande_refusee")
def _():
    session([("SORTIE immat=VW-987-XY", motif("commande_refusee"))], identification="ENTREE-1")
    verifier(en_cours("VW-987-XY") == 1, "la sortie a été enregistrée alors que la commande est refusée")


# ================================================================ EXERCICE 5
def sortie(plaque, attendu, borne="SORTIE-1"):
    return session([(f"SORTIE immat={plaque}", attendu)], identification=borne)[0]


def incident(n):
    ligne = sql(f"SELECT typeIncident || '|' || COALESCE(plaqueLue, '') || '|' || idBorne || '|' || CASE WHEN incidentResolu THEN 'oui' ELSE 'non' END "
                f"FROM Incident WHERE idIncident = {n}")
    verifier(ligne != "", f"l'incident {n} annoncé dans la réponse n'existe pas dans la base")
    t, p, b, r = ligne.split("|")
    return {"type": t, "plaque": p, "borne": b, "resolu": r}


@avec_base_neuve(5, "véhicule présent (VW-987-XY) -> OUVRE, et l'heure de sortie est notée")
def _():
    sortie("VW-987-XY", "OUVRE")
    verifier(en_cours("VW-987-XY") == 0, "OUVRE reçu, mais le stationnement de VW-987-XY est toujours en cours")
    verifier(en_cours() == 5, f"il devrait rester 5 stationnements en cours, il y en a {en_cours()}")
    n = sql_int("SELECT COUNT(*) FROM Stationnement WHERE immatriculation = 'VW-987-XY' "
                "AND dateHeureSortie IS NOT NULL AND dateHeureSortie > now() - interval '1 minute'")
    verifier(n == 1, "l'heure de sortie enregistrée n'est pas l'heure actuelle")


@avec_base_neuve(5, "abonnement expiré mais véhicule présent (RS-654-TV) -> OUVRE (la sortie ouvre toujours)")
def _():
    sortie("RS-654-TV", "OUVRE")
    verifier(en_cours("RS-654-TV") == 0, "le stationnement de RS-654-TV est toujours en cours")


@avec_base_neuve(5, "sortie sans entrée (AB-123-CD) -> OUVRE incident=N, incident 'sortie sans entree' en base")
def _():
    rep = sortie("AB-123-CD", ouvre_incident)
    i = incident(numero(rep))
    verifier(i["type"] == "sortie sans entree", f"type d'incident : {i['type']!r}, attendu 'sortie sans entree'")
    verifier(i["plaque"] == "AB-123-CD", f"plaque de l'incident : {i['plaque']!r}, attendu 'AB-123-CD'")
    verifier(i["borne"] == "SORTIE-1", f"borne de l'incident : {i['borne']!r}, attendu 'SORTIE-1'")
    verifier(i["resolu"] == "non", "un nouvel incident doit être non résolu")
    verifier(numero(rep) == 57, f"numéro d'incident {numero(rep)}, attendu 57 (le jeu de données s'arrête à 56)")


@avec_base_neuve(5, "deux sorties de suite pour la même voiture -> OUVRE puis OUVRE incident=N")
def _():
    sortie("VW-987-XY", "OUVRE")
    rep = sortie("VW-987-XY", ouvre_incident)
    verifier(incident(numero(rep))["type"] == "sortie sans entree", "mauvais type d'incident")


@avec_base_neuve(5, "véhicule inconnu (EF-456-GH) -> OUVRE incident=N")
def _():
    rep = sortie("EF-456-GH", ouvre_incident)
    verifier(incident(numero(rep))["plaque"] == "EF-456-GH", "la plaque lue n'est pas enregistrée dans l'incident")


@avec_base_neuve(5, "plaque illisible à la sortie (AB-12-CD) -> OUVRE incident=N, type 'plaque illisible'")
def _():
    rep = sortie("AB-12-CD", ouvre_incident)
    i = incident(numero(rep))
    verifier(i["type"] == "plaque illisible", f"type d'incident : {i['type']!r}, attendu 'plaque illisible'")
    verifier(i["plaque"] == "AB-12-CD", f"plaque lue : {i['plaque']!r}, attendu 'AB-12-CD'")
    verifier(en_cours() == 6, "un stationnement a été modifié pour une plaque illisible")


@avec_base_neuve(5, "deux incidents de suite -> numéros consécutifs")
def _():
    n1 = numero(sortie("AB-123-CD", ouvre_incident))
    n2 = numero(sortie("AB-12-CD", ouvre_incident, borne="SORTIE-2"))
    verifier(n2 == n1 + 1, f"numéros {n1} puis {n2}, attendu deux numéros consécutifs")
    verifier(incident(n2)["borne"] == "SORTIE-2", "l'incident n'est pas rattaché à la bonne borne")


@avec_base_neuve(5, "entrée puis sortie de la même voiture -> OUVRE, OUVRE, plus rien en cours")
def _():
    entree("AB-123-CD", "OUVRE")
    sortie("AB-123-CD", "OUVRE")
    verifier(en_cours("AB-123-CD") == 0, "le stationnement est toujours en cours")
    n = sql_int("SELECT COUNT(*) FROM Stationnement WHERE immatriculation = 'AB-123-CD'")
    verifier(n == 5, f"AB-123-CD devrait avoir 5 stationnements (4 anciens + 1), il en a {n}")


def t_sortie_erreur(ligne, attendu, nom, borne="SORTIE-1"):
    @avec_base_neuve(5, nom)
    def _():
        session([(ligne, attendu)], identification=borne)
        verifier(en_cours() == 6, "la base a été modifiée alors que la réponse est une erreur")


t_sortie_erreur("SORTIE", motif("syntaxe"), "SORTIE sans paramètre -> syntaxe")
t_sortie_erreur("SORTIE immat=", motif("syntaxe"), "SORTIE immat= -> syntaxe")
t_sortie_erreur("SORTIE immat=VW-987-XY toto=1", motif("syntaxe"), "SORTIE avec un paramètre en trop -> syntaxe")
t_sortie_erreur("SORTIE plaque=VW-987-XY", motif("syntaxe"), "SORTIE avec une mauvaise clé -> syntaxe")
t_sortie_erreur("SORTIE immat=VW-987-XY", motif("borne_non_identifiee"), "SORTIE avant BORNE -> borne_non_identifiee",
                borne=None)
t_sortie_erreur("SORTIE immat=VW-987-XY", motif("commande_refusee"),
                "borne d'entrée qui envoie SORTIE -> commande_refusee", borne="ENTREE-2")


# ================================================================ EXERCICE 6
@avec_base_neuve(6, "PLACES -> OK libres=114 (120 places - 6 en cours)")
def _():
    session([("PLACES", "OK libres=114")], identification="ENTREE-1")


@avec_base_neuve(6, "PLACES suit les entrées et les sorties (114 -> 113 -> 114)")
def _():
    e = Borne()
    try:
        e.identifier("ENTREE-1")
        e.echange("PLACES", "OK libres=114")
        e.echange("ENTREE immat=AB-123-CD", "OUVRE")
        e.echange("PLACES", "OK libres=113")
        sortie("AB-123-CD", "OUVRE")
        e.echange("PLACES", "OK libres=114")
        e.echange("BYE", "OK")
    finally:
        e.fermer()


@avec_base_neuve(6, "PLACES quand le parking est complet -> OK libres=0")
def _():
    sql("UPDATE Parking SET nbPlacesTotal = 6 WHERE idParking = 1")
    session([("PLACES", "OK libres=0")], identification="ENTREE-2")


@avec_base_neuve(6, "PLACES lit la base à chaque fois (changement de capacité pris en compte)")
def _():
    e = Borne()
    try:
        e.identifier("ENTREE-1")
        e.echange("PLACES", "OK libres=114")
        sql("UPDATE Parking SET nbPlacesTotal = 50 WHERE idParking = 1")
        e.echange("PLACES", "OK libres=44")
        e.echange("BYE", "OK")
    finally:
        e.fermer()


t6 = [
    ("PLACES", motif("borne_non_identifiee"), "PLACES avant BORNE -> borne_non_identifiee", None),
    ("PLACES", motif("commande_refusee"), "PLACES depuis une borne de sortie -> commande_refusee", "SORTIE-1"),
    ("PLACES x=1", motif("syntaxe"), "PLACES avec un paramètre -> syntaxe", "ENTREE-1"),
    ("PLACES ", motif("syntaxe"), "'PLACES ' (espace à la fin) -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=FORCE", motif("borne_non_identifiee"), "INCIDENT avant BORNE -> borne_non_identifiee", None),
    ("INCIDENT", motif("syntaxe"), "INCIDENT sans paramètre -> syntaxe", "ENTREE-1"),
    ("INCIDENT immat=AB-12-CD", motif("syntaxe"), "INCIDENT sans type -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=", motif("syntaxe"), "INCIDENT type= (vide) -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=FORCE toto=1", motif("syntaxe"), "INCIDENT avec un paramètre inconnu -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=FORCE type=FORCE", motif("syntaxe"), "INCIDENT avec type répété -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=FORCE immat=A immat=B", motif("syntaxe"), "INCIDENT avec immat répété -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=FORCE immat=A toto=1", motif("syntaxe"), "INCIDENT avec 3 paramètres -> syntaxe", "ENTREE-1"),
    ("INCIDENT type=TOTO", motif("type_inconnu"), "INCIDENT type=TOTO -> type_inconnu", "ENTREE-1"),
    ("INCIDENT type=illisible", motif("type_inconnu"), "INCIDENT type=illisible (minuscules) -> type_inconnu", "ENTREE-1"),
    ("INCIDENT type=PANNE", motif("type_inconnu"), "INCIDENT type=PANNE (réservé au gérant) -> type_inconnu", "SORTIE-1"),
]
for ligne, attendu, nom, borne in t6:
    def fabrique(ligne=ligne, attendu=attendu, borne=borne):
        def _():
            session([(ligne, attendu)], identification=borne)
            nb = sql_int("SELECT COUNT(*) FROM Incident")
            verifier(nb == 6, "un incident a été créé alors que la réponse est une erreur")
        return _
    avec_base_neuve(6, nom)(fabrique())


@avec_base_neuve(6, "INCIDENT type=ILLISIBLE immat=AB-12-CD -> OK incident=57, enregistré en base")
def _():
    rep = session([("INCIDENT type=ILLISIBLE immat=AB-12-CD", ok_incident)], identification="ENTREE-1")[0]
    i = incident(numero(rep))
    verifier(numero(rep) == 57, f"numéro {numero(rep)}, attendu 57")
    verifier(i["type"] == "plaque illisible", f"type {i['type']!r}, attendu 'plaque illisible'")
    verifier(i["plaque"] == "AB-12-CD", f"plaque lue {i['plaque']!r}, attendu 'AB-12-CD'")
    verifier(i["borne"] == "ENTREE-1", f"borne {i['borne']!r}, attendu 'ENTREE-1'")
    verifier(i["resolu"] == "non", "un nouvel incident doit être non résolu")


@avec_base_neuve(6, "INCIDENT type=FORCE (sans immat) -> OK incident=N, plaque vide en base")
def _():
    rep = session([("INCIDENT type=FORCE", ok_incident)], identification="SORTIE-2")[0]
    i = incident(numero(rep))
    verifier(i["type"] == "passage en force", f"type {i['type']!r}, attendu 'passage en force'")
    verifier(i["plaque"] == "", f"plaque lue {i['plaque']!r}, attendu NULL")
    verifier(i["borne"] == "SORTIE-2", f"borne {i['borne']!r}, attendu 'SORTIE-2'")


@avec_base_neuve(6, "INCIDENT type=FORCE immat=VW-987-XY depuis une borne d'entrée -> OK incident=N")
def _():
    rep = session([("INCIDENT type=FORCE immat=VW-987-XY", ok_incident)], identification="ENTREE-2")[0]
    verifier(incident(numero(rep))["plaque"] == "VW-987-XY", "plaque lue mal enregistrée")


@avec_base_neuve(6, "INCIDENT avec les paramètres dans l'autre ordre (immat=… type=…) -> OK")
def _():
    rep = session([("INCIDENT immat=AB-12-CD type=ILLISIBLE", ok_incident)], identification="ENTREE-1")[0]
    verifier(incident(numero(rep))["type"] == "plaque illisible", "mauvais type")


@avec_base_neuve(6, "deux INCIDENT dans la même session -> numéros consécutifs")
def _():
    r1, r2 = session([("INCIDENT type=FORCE", ok_incident),
                      ("INCIDENT type=ILLISIBLE immat=ZZ", ok_incident)], identification="ENTREE-1")
    verifier(numero(r2) == numero(r1) + 1, f"numéros {numero(r1)} puis {numero(r2)}")


# ================================================================ EXERCICE 7
@avec_base_neuve(7, "cas 1 + cas 4 du rapport : AB-123-CD entre puis ressort")
def _():
    session([("ENTREE immat=AB-123-CD", "OUVRE")], identification="ENTREE-1")
    session([("SORTIE immat=AB-123-CD", "OUVRE")], identification="SORTIE-1")


@avec_base_neuve(7, "cas 2 du rapport : EF-456-GH sans abonnement -> REFUS motif=non_abonne")
def _():
    session([("ENTREE immat=EF-456-GH", "REFUS motif=non_abonne")], identification="ENTREE-1")


@avec_base_neuve(7, "cas 3 + cas 5 du rapport, dans l'ordre : incidents 57 puis 58")
def _():
    session([("ENTREE immat=AB-12-CD", motif("plaque_invalide")),
             ("INCIDENT type=ILLISIBLE immat=AB-12-CD", "OK incident=57")], identification="ENTREE-1")
    session([("SORTIE immat=NP-321-QR", "OUVRE incident=58")], identification="SORTIE-1")


@avec_base_neuve(7, "journée complète : 4 bornes en parallèle, base cohérente à la fin")
def _():
    erreurs = []

    def borne_entree(id_b, plaques):
        try:
            session([(f"ENTREE immat={p}", "OUVRE") for p in plaques] + [("PLACES", commence_par("OK libres="))],
                    identification=id_b)
        except Echec as e:
            erreurs.append(f"{id_b} : {e}")

    def borne_sortie(id_b, plaques):
        try:
            session([(f"SORTIE immat={p}", "OUVRE") for p in plaques], identification=id_b)
        except Echec as e:
            erreurs.append(f"{id_b} : {e}")

    fils = [threading.Thread(target=borne_entree, args=("ENTREE-1", ["AB-123-CD", "CD-333-EF"])),
            threading.Thread(target=borne_entree, args=("ENTREE-2", ["AB-456-CD", "PQ-777-RS"])),
            threading.Thread(target=borne_sortie, args=("SORTIE-1", ["VW-987-XY", "CD-222-EF"])),
            threading.Thread(target=borne_sortie, args=("SORTIE-2", ["LM-666-NP", "KL-345-MN"]))]
    for f in fils:
        f.start()
    for f in fils:
        f.join()
    if erreurs:
        raise Echec(" ; ".join(erreurs))
    verifier(en_cours() == 6, f"6 en cours attendus (6 + 4 entrées - 4 sorties), il y en a {en_cours()}")
    session([("PLACES", "OK libres=114")], identification="ENTREE-1")


# ---------------------------------------------------------------- lancement
def lancer(exercices):
    bilan = {}
    for ex in exercices:
        print(f"\n{GRAS}Exercice {ex}{FIN}")
        reussis, total = 0, 0
        for nom, f in TESTS.get(ex, []):
            total += 1
            try:
                res = f()
                if res == "ignoré":
                    total -= 1
                    if VERBEUX:
                        print(f"  {GRIS}-  {nom} (ignoré à ce niveau){FIN}")
                    continue
                reussis += 1
                if VERBEUX:
                    print(f"  {VERT}✓{FIN}  {nom}")
            except Echec as e:
                print(f"  {ROUGE}✗{FIN}  {nom}")
                print(f"       {ROUGE}{e}{FIN}")
                journal = getattr(e, "journal", None)
                if journal:
                    print(f"       {GRIS}échange : " + "  ".join(journal) + FIN)
            except Exception as e:  # bug du script lui-même : on l'affiche sans tout arrêter
                print(f"  {JAUNE}!{FIN}  {nom} : erreur inattendue du script : {e!r}")
        couleur = VERT if reussis == total else ROUGE
        print(f"  {couleur}{reussis}/{total} tests réussis{FIN}")
        bilan[ex] = (reussis, total)
    return bilan


def main():
    global NIVEAU
    args = [a for a in sys.argv[1:] if not a.startswith("-")]
    if not args or not args[0].isdigit() or not 1 <= int(args[0]) <= 7:
        print(__doc__)
        sys.exit(1)
    NIVEAU = int(args[0])
    try:
        socket.create_connection((HOTE, PORT), timeout=DELAI).close()
    except OSError:
        print(f"{ROUGE}Impossible de se connecter à {HOTE}:{PORT}. Lance d'abord ton serveur Java.{FIN}")
        sys.exit(1)
    exercices = [NIVEAU] if "--seul" in sys.argv else list(range(1, NIVEAU + 1))
    bilan = lancer(exercices)

    print()
    tout_ok = all(r == t for r, t in bilan.values())
    if tout_ok:
        print(f"{VERT}{GRAS}Exercice {NIVEAU} validé.{FIN}" +
              (f" Tu peux passer à l'exercice {NIVEAU + 1}." if NIVEAU < 7 else " Le serveur est complet."))
    else:
        ratés = [str(ex) for ex, (r, t) in bilan.items() if r != t]
        print(f"{ROUGE}{GRAS}Pas encore : des tests échouent (exercice {', '.join(ratés)}).{FIN}")
        if any(int(x) < NIVEAU for x in ratés):
            print("Un exercice précédent ne passe plus : une modification récente a cassé quelque chose.")
    sys.exit(0 if tout_ok else 1)


if __name__ == "__main__":
    main()
