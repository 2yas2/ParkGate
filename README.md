# SAÉ BD et Réseau : Parking Les Tilleuls

L3 Informatique, CY Cergy Paris Université, 2026-2027, TD C
Yassine Ait Talb, Youssef Boumrah, Bilal Boughatf

Parking privé de 120 places réservé aux abonnés. La borne (Python) lit la plaque, le serveur (Java) vérifie dans la base PostgreSQL et décide si la barrière s'ouvre. Le site (PHP) sert aux visiteurs, aux abonnés et au gérant.

## Contenu du dossier

- `Rapport_FINAL.pdf` : le rapport (partie II pour la base et le site, partie III pour le réseau)
- `GRILLE.ods` : la grille critériée réseau
- `bd/` : `01_schema.sql` (tables), `02_donnees.sql` (jeu de données), `03_requetes.sql` (les 10 requêtes)
- `serveur-java/` : le serveur (`src/`), les tests JUnit (`test/`) et les librairies (`lib/`)
- `borne-python/borne.py` : la borne
- `web/` : le site (`Projet_Parking/`) et la connexion à la base (`parking_bd.php`)

## Comptes de test

| Rôle | Login | Mot de passe |
|---|---|---|
| Gérant | `gerant` | `gerantParking` |
| Abonné | `lmartin` | `userParking` |

Ils sont créés par `02_donnees.sql`. `lmartin` a un abonnement annuel actif avec deux voitures (AB-123-CD et AB-456-CD) et un historique de stationnements.

## Lancer le projet

Il faut PostgreSQL, un JDK (21 par exemple), Python 3 et PHP avec `pdo_pgsql`. Un terminal par programme. Les commandes sont pour Windows (PowerShell) ; sous Linux on met `:` à la place de `;` dans le classpath et `python3` à la place de `py`.

### 1. La base

Créer une base `parking`, puis exécuter `bd/01_schema.sql` et `bd/02_donnees.sql` dans cet ordre (pgAdmin, DBeaver ou psql).
Attention : `01_schema.sql` supprime les tables du projet si elles existent déjà.

Mettre ensuite son utilisateur et son mot de passe PostgreSQL dans :
- `serveur-java/src/Configuration.java`
- `web/parking_bd.php`

(par défaut c'est `localhost:5432/parking` avec l'utilisateur `yas`)

### 2. Le serveur

```powershell
cd serveur-java/src
javac *.java
java -cp ".;../lib/postgresql-42.7.4.jar" Server
```

Il écoute sur le port 5000. Pour un autre port : `java -cp ".;../lib/postgresql-42.7.4.jar" Server 6000`.
Les échanges sont écrits dans `serveur.log`.

### 3. La borne

```powershell
cd borne-python
py borne.py ENTREE-1
```

Forme complète : `py borne.py IDENTIFIANT [adresse] [port]` (par défaut `127.0.0.1` et `5000`). Pour une borne de sortie : `py borne.py SORTIE-1`.

Ensuite on tape une plaque, ou :
- `PLACES` pour avoir les places libres (borne d'entrée)
- `FORCE` pour signaler une barrière forcée
- `QUITTER` pour arrêter

Plaques pour tester : `AB-123-CD` (acceptée), `EF-456-GH` (pas abonnée), `JK-789-LM` (abonnement expiré), `AB-12-CD` (plaque illisible), et `NP-321-QR` à la sortie (sortie sans entrée).

### 4. Le site

```powershell
php -S 127.0.0.1:8000 -t web/Projet_Parking
```

Puis ouvrir http://127.0.0.1:8000/ et se connecter avec un des comptes de test.

## Tester avec netcat

En client (le serveur Java doit tourner) :

```
ncat 127.0.0.1 5000
BORNE id=ENTREE-1
PLACES
BYE
```

Réponses attendues : `OK sens=E`, `OK libres=114`, `OK`. Les échanges sont expliqués dans les parties 11 et 12 du rapport.

En serveur : lancer `ncat -lk 5001`, puis `py borne.py ENTREE-1 127.0.0.1 5001` dans un autre terminal et répondre à la place du serveur. La borne attend 3 secondes max par réponse, et l'afficheur se connecte en premier au lancement.

## Tests automatiques

Les tests JUnit sont dans `serveur-java/test` (lancés depuis IntelliJ).
