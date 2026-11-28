import socket
import sys
import threading
import time
# 2 éléments attendus : nom du script et id de la borne
if len(sys.argv) != 2:
    print("Utilisation : py borne.py ENTREE-1")
    sys.exit(1)

# sys.argv[0] => "borne.py" | sys.argv[1] => l'identifiant 
id_borne = sys.argv[1]

def lire_reponse(lecteur,commande):
    reponse = lecteur.readline().strip()
    if not reponse:
        raise ConnectionError(f"Aucune réponse de Java après {commande}")
    return reponse

def afficher_places():
    while True:
        try:
            # Afficheur utilise sa propre connexion avec Java
            with socket.create_connection(("127.0.0.1", 5000), timeout=3) as connexion:
                with connexion.makefile("r", encoding="utf-8") as lecteur:
                    commande = f"BORNE id={id_borne}\n"
                    connexion.sendall(commande.encode("utf-8"))
                    reponse = lecteur.readline().strip()

                    if not reponse:
                        raise ConnectionError("Java a fermé la connexion.")

                    if reponse == "OK sens=E":
                        connexion.sendall(b"PLACES\n")
                        resultat = lire_reponse(lecteur,"PLACES")

                        if resultat.startswith("OK libres="):
                            # "OK libres=114" => "114".
                            nombre = resultat.removeprefix("OK libres=")
                            print(f"\nPlaces libres : {nombre}", flush=True)
                        else:
                            print("\nRéponse à PLACES :", resultat)

                    connexion.sendall(b"BYE\n")
                    #Verifier la reponse 
                    lire_reponse(lecteur,"BYE")

                    # Arrêter l'afficheur si la borne est une sortie ou est inconnue
                    if reponse in ("OK sens=S", "ERR motif=borne_inconnue"):
                        return

        except OSError as erreur:
            print("\nErreur de l'afficheur :", erreur)

        #Afficheur attend ici
        time.sleep(60)

# Thread permet de lancer l'afficheur en parallele de la saisie des plaques
threading.Thread(target=afficher_places, daemon=True).start()
while True: 
    # Prend la plaque en entrée 
    try: 
        plaque = input("Tapez une plaque puis appuie sur Entrée ou Tapez QUITTER pour quitter:")
    except EOFError:
        break
    #Quitter le programme   
    if plaque.strip().upper() == "QUITTER":
        break
    #Ignorer une ligne vide (s'il y a) avant d'ouvrir une connexion 
    if not plaque.strip():
        continue

    print("Voici la plaque :", plaque)
    try:
    # Overture d'une connexion sur l'adresse 127.0.0.1 port 5000 avec temps limite de 3s
       with socket.create_connection(("127.0.0.1",5000), timeout=3) as connexion:
           commande = f"BORNE id={id_borne}\n"
           #Envoie de la commande 
           connexion.sendall(commande.encode("utf-8"))
       
           with connexion.makefile("r",encoding="utf-8") as lecteur:
               reponse = lecteur.readline().strip()

               if not reponse:
                   raise ConnectionError("Java a fermé la connexion sans répondre.")
               
               print("Réponse du serveur :",reponse)

               if reponse == "OK sens=E":
                   action = "ENTREE"
               elif reponse == "OK sens=S":
                   action = "SORTIE"
               else:
                   action = None
                   print("Identification refusée, Plaque non envoyée")

               if action is not None and plaque.strip().upper() == "FORCE":
                   # Passage en FORCE 
                   connexion.sendall(b"INCIDENT type=FORCE\n")
                   reponse_incident = lire_reponse(lecteur, "INCIDENT type=FORCE")
                   print("Signalement :", reponse_incident)

               elif action is not None and plaque.strip().upper() == "PLACES":
                   #Borne entrée demande les places libres
                   if action == "ENTREE":
                       connexion.sendall(b"PLACES\n")
                       reponse_places = lire_reponse(lecteur, "PLACES")
                       print("Reponse du serveur :",reponse_places)
                   else:
                       print("Les places libres sont affichées à la borne d'entrée")

               elif action is not None: 
                   commande = f"{action} immat={plaque}\n"
                   connexion.sendall(commande.encode("utf-8"))
                   decision = lecteur.readline().strip()

                   if not decision : 
                       raise ConnectionError("Java a fermé la connexion avant sa decision")
                   print("Décision du serveur :", decision)

                   if decision =="OUVRE" or decision.startswith("OUVRE incident="):
                       print("Barrière ouverte")

                   else:
                       print("Barrière fermée.")

                   #Plaque illisible 
                   if action == "ENTREE" and decision =="ERR motif=plaque_invalide":
                       commande = f"INCIDENT type=ILLISIBLE immat={plaque}\n"
                       connexion.sendall(commande.encode("utf-8"))   

                       reponse_incident = lire_reponse(lecteur, "INCIDENT type=ILLISIBLE")
                       print("Signalement :", reponse_incident)

               connexion.sendall(b"BYE\n")
               fin_session = lire_reponse(lecteur,"BYE")
               print("Fin de Session :", fin_session)

    except TimeoutError : 
        print("Délai dépassé pendant la connexion ou l'echange avec le serveur.")
    except OSError as erreur:
        print("Erreur de connexion :", erreur)
    else:
        print("Connexion fermée")
