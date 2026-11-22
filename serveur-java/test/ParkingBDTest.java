import org.junit.jupiter.api.AfterEach;
import org.junit.jupiter.api.BeforeEach;
import org.junit.jupiter.api.DisplayName;
import org.junit.jupiter.api.Test;

import java.nio.file.Files;
import java.nio.file.Path;
import java.sql.*;
import java.util.ArrayList;
import java.util.List;
import java.util.concurrent.CountDownLatch;
import java.util.concurrent.atomic.AtomicInteger;

import static org.junit.jupiter.api.Assertions.*;

/**
 * Tests de ParkingBD contre la vraie base PostgreSQL "parking".
 */
public class ParkingBDTest {

    private static final Path DOSSIER_BD = Path.of("..", "bd");

    private ParkingBD bd;
    private Connection verif;


    @BeforeEach
    void preparer() throws Exception {
        verif = DriverManager.getConnection(Configuration.DATABASE_LINK,
                Configuration.DATABASE_USER, Configuration.DATABASE_PASSWORD);
        try (Statement st = verif.createStatement()) {
            st.execute("SET lock_timeout = '3s'");
        }
        executerScript(DOSSIER_BD.resolve("01_schema.sql"));
        executerScript(DOSSIER_BD.resolve("02_donnees.sql"));
        bd = new ParkingBD();
    }

    @AfterEach
    void nettoyer() throws SQLException {
        if (bd != null) bd.close();
        if (verif != null) verif.close();
    }

    /** Exécute un fichier .sql requête par requête (les lignes de commentaire sont ignorées). */
    private void executerScript(Path fichier) throws Exception {
        if (!Files.exists(fichier)) {
            fail("script introuvable : " + fichier.toAbsolutePath()
                    + " (modifie DOSSIER_BD en haut de ParkingBDTest)");
        }
        StringBuilder sansCommentaires = new StringBuilder();
        for (String ligne : Files.readAllLines(fichier)) {
            if (!ligne.trim().startsWith("--")) {
                sansCommentaires.append(ligne).append('\n');
            }
        }
        try (Statement st = verif.createStatement()) {
            for (String requete : sansCommentaires.toString().split(";\\s*\n")) {
                String r = requete.trim();
                if (r.isEmpty() || r.equalsIgnoreCase("BEGIN") || r.equalsIgnoreCase("COMMIT")) continue;
                st.execute(r);
            }
        }
    }

    /** Petit outil : exécute une requête qui renvoie un seul entier (un COUNT, un id…). */
    private int entier(String requete) throws SQLException {
        try (Statement st = verif.createStatement(); ResultSet rs = st.executeQuery(requete)) {
            rs.next();
            return rs.getInt(1);
        }
    }

    private void modifier(String requete) throws SQLException {
        try (Statement st = verif.createStatement()) {
            st.executeUpdate(requete);
        }
    }

    private int enCours() throws SQLException {
        return entier("SELECT COUNT(*) FROM Stationnement WHERE dateHeureSortie IS NULL");
    }

    private int enCours(String immat) throws SQLException {
        return entier("SELECT COUNT(*) FROM Stationnement WHERE dateHeureSortie IS NULL "
                + "AND immatriculation = '" + immat + "'");
    }

    // ------------------------------------------------------------ sensBorne / parkingBorne

    @Test
    @DisplayName("sensBorne : ENTREE-1 -> E, SORTIE-2 -> S")
    void sensBorneExistante() throws SQLException {
        assertEquals("E", bd.sensBorne("ENTREE-1"));
        assertEquals("E", bd.sensBorne("ENTREE-2"));
        assertEquals("S", bd.sensBorne("SORTIE-1"));
        assertEquals("S", bd.sensBorne("SORTIE-2"));
    }

    @Test
    @DisplayName("sensBorne : borne inconnue -> null")
    void sensBorneInconnue() throws SQLException {
        assertNull(bd.sensBorne("TOTO"));
        assertNull(bd.sensBorne("entree-1"), "la recherche doit respecter la casse");
    }

    @Test
    @DisplayName("sensBorne : jokers et injection SQL -> null")
    void sensBornePieges() throws SQLException {
        assertNull(bd.sensBorne("ENTREE_1"), "_ ne doit pas servir de joker (piège du LIKE)");
        assertNull(bd.sensBorne("ENTREE%"), "% ne doit pas servir de joker (piège du LIKE)");
        assertNull(bd.sensBorne("' OR '1'='1"), "injection SQL acceptée : la requête n'utilise pas de ?");
    }

    @Test
    @DisplayName("parkingBorne : toutes les bornes sont dans le parking 1")
    void parkingBorne() throws SQLException {
        assertEquals(1, bd.parkingBorne("ENTREE-1"));
        assertEquals(1, bd.parkingBorne("SORTIE-2"));
    }

    // ------------------------------------------------------------ estPresent

    @Test
    @DisplayName("estPresent : VW-987-XY est garé -> true")
    void presentGare() throws SQLException {
        assertTrue(bd.estPresent("VW-987-XY"));
    }

    @Test
    @DisplayName("estPresent : AB-123-CD n'a que des stationnements terminés -> false")
    void presentHistoriqueSeulement() throws SQLException {
        assertFalse(bd.estPresent("AB-123-CD"), "les anciens stationnements ne comptent pas");
    }

    @Test
    @DisplayName("estPresent : plaque inconnue -> false")
    void presentInconnue() throws SQLException {
        assertFalse(bd.estPresent("EF-456-GH"));
    }

    // ------------------------------------------------------------ estCouvert

    @Test
    @DisplayName("estCouvert : abonné valide, abonné expiré -> true ; inconnu -> false")
    void couvert() throws SQLException {
        assertTrue(bd.estCouvert("AB-123-CD"));
        assertTrue(bd.estCouvert("JK-789-LM"), "un abonnement expiré couvre quand même la plaque");
        assertFalse(bd.estCouvert("EF-456-GH"));
    }

    // ------------------------------------------------------------ aAbonnementValide

    @Test
    @DisplayName("aAbonnementValide : abonnement actif en cours -> true")
    void valideActif() throws SQLException {
        assertTrue(bd.aAbonnementValide("AB-123-CD"));
        assertTrue(bd.aAbonnementValide("PQ-777-RS"));
    }

    @Test
    @DisplayName("aAbonnementValide : un ancien expiré + un valide (VW-987-XY) -> true")
    void valideParmiPlusieurs() throws SQLException {
        assertTrue(bd.aAbonnementValide("VW-987-XY"), "il faut regarder TOUS les abonnements, pas le premier");
    }

    @Test
    @DisplayName("aAbonnementValide : statut expire ou resilie -> false")
    void valideStatut() throws SQLException {
        assertFalse(bd.aAbonnementValide("JK-789-LM"), "statut 'expire'");
        assertFalse(bd.aAbonnementValide("ZA-111-BC"), "statut 'resilie'");
    }

    @Test
    @DisplayName("aAbonnementValide : statut actif mais date de fin passée -> false")
    void valideDate() throws SQLException {
        assertFalse(bd.aAbonnementValide("NP-321-QR"), "les dates doivent être vérifiées, pas seulement le statut");
    }

    @Test
    @DisplayName("aAbonnementValide : le premier et le dernier jour comptent")
    void valideBornesIncluses() throws SQLException {
        modifier("UPDATE Abonnement SET dateFin = CURRENT_DATE WHERE idAbonnement = 1");
        assertTrue(bd.aAbonnementValide("AB-123-CD"), "le dernier jour de l'abonnement doit être valide");
        modifier("UPDATE Abonnement SET dateDebut = CURRENT_DATE, dateFin = CURRENT_DATE + 30 WHERE idAbonnement = 1");
        assertTrue(bd.aAbonnementValide("AB-123-CD"), "le premier jour de l'abonnement doit être valide");
    }

    @Test
    @DisplayName("aAbonnementValide : plaque inconnue -> false")
    void valideInconnue() throws SQLException {
        assertFalse(bd.aAbonnementValide("EF-456-GH"));
    }

    // ------------------------------------------------------------ entrer

    @Test
    @DisplayName("entrer : de la place -> true, et le stationnement est créé")
    void entrerOk() throws SQLException {
        assertTrue(bd.entrer("AB-123-CD", 1));
        assertEquals(1, enCours("AB-123-CD"));
        assertEquals(7, enCours());
    }

    @Test
    @DisplayName("entrer : parking complet -> false, rien n'est créé")
    void entrerComplet() throws SQLException {
        modifier("UPDATE Parking SET nbPlacesTotal = 6 WHERE idParking = 1");
        assertFalse(bd.entrer("AB-123-CD", 1));
        assertEquals(6, enCours());
    }

    @Test
    @DisplayName("entrer : plus de voitures que de places (capacité réduite) -> false")
    void entrerSurcapacite() throws SQLException {
        modifier("UPDATE Parking SET nbPlacesTotal = 3 WHERE idParking = 1");
        assertFalse(bd.entrer("AB-123-CD", 1), "il faut >= et pas == dans le test de capacité");
    }

    @Test
    @DisplayName("entrer : dernière place -> la 1re voiture entre, la 2e est refusée")
    void entrerDernierePlace() throws SQLException {
        modifier("UPDATE Parking SET nbPlacesTotal = 7 WHERE idParking = 1");
        assertTrue(bd.entrer("AB-123-CD", 1));
        assertFalse(bd.entrer("AB-456-CD", 1));
    }

    @Test
    @DisplayName("entrer : après un refus, le verrou est libéré (rollback fait)")
    void entrerVerrouLibere() throws SQLException {
        modifier("UPDATE Parking SET nbPlacesTotal = 6 WHERE idParking = 1");
        assertFalse(bd.entrer("AB-123-CD", 1));
        // si entrer() n'a pas fait de rollback, cet UPDATE attend le verrou -> erreur au bout de 3 s
        modifier("UPDATE Parking SET nbPlacesTotal = 120 WHERE idParking = 1");
        assertTrue(bd.entrer("AB-123-CD", 1));
    }

    @Test
    @DisplayName("entrer : la connexion revient en autocommit après coup")
    void entrerAutocommit() throws SQLException {
        assertTrue(bd.entrer("AB-123-CD", 1));
        // sortir() fait un UPDATE sans commit : visible par une autre connexion seulement si autocommit est revenu
        assertTrue(bd.sortir("AB-123-CD"));
        assertEquals(0, enCours("AB-123-CD"), "la sortie n'est pas validée : setAutoCommit(true) oublié ?");
    }

    @Test
    @DisplayName("entrer : 5 voitures pour 1 place en même temps -> une seule entre (x10)")
    void entrerConcurrence() throws Exception {
        String[] plaques = {"AB-123-CD", "AB-456-CD", "CD-333-EF", "CD-444-EF", "PQ-777-RS"};
        for (int essai = 1; essai <= 10; essai++) {
            if (essai > 1) {
                bd.close();
                executerScript(DOSSIER_BD.resolve("01_schema.sql"));
                executerScript(DOSSIER_BD.resolve("02_donnees.sql"));
                bd = new ParkingBD();
            }
            modifier("UPDATE Parking SET nbPlacesTotal = 7 WHERE idParking = 1");

            List<ParkingBD> connexions = new ArrayList<>();
            for (int i = 0; i < plaques.length; i++) connexions.add(new ParkingBD()); // 1 connexion par borne
            CountDownLatch depart = new CountDownLatch(1);
            AtomicInteger entrees = new AtomicInteger();
            List<String> erreurs = new ArrayList<>();
            List<Thread> fils = new ArrayList<>();
            for (int i = 0; i < plaques.length; i++) {
                final int k = i;
                Thread t = new Thread(() -> {
                    try {
                        depart.await();
                        if (connexions.get(k).entrer(plaques[k], 1)) entrees.incrementAndGet();
                    } catch (Exception e) {
                        synchronized (erreurs) { erreurs.add(e.getMessage()); }
                    }
                });
                fils.add(t);
                t.start();
            }
            depart.countDown();                       // les 5 partent en même temps
            for (Thread t : fils) t.join();
            for (ParkingBD p : connexions) p.close();

            assertTrue(erreurs.isEmpty(), "essai " + essai + " : erreurs " + erreurs);
            assertEquals(1, entrees.get(), "essai " + essai + " : nombre de voitures entrées pour 1 place");
            assertEquals(7, enCours(), "essai " + essai + " : stationnements en cours");
        }
    }

    // ------------------------------------------------------------ sortir

    @Test
    @DisplayName("sortir : voiture garée -> true, et l'heure de sortie est remplie")
    void sortirOk() throws SQLException {
        assertTrue(bd.sortir("VW-987-XY"));
        assertEquals(0, enCours("VW-987-XY"));
        assertEquals(5, enCours());
    }

    @Test
    @DisplayName("sortir : voiture pas dans le parking -> false, rien ne change")
    void sortirAbsente() throws SQLException {
        assertFalse(bd.sortir("AB-123-CD"));
        assertFalse(bd.sortir("EF-456-GH"));
        assertEquals(6, enCours());
    }

    @Test
    @DisplayName("sortir : deux fois de suite -> true puis false")
    void sortirDeuxFois() throws SQLException {
        assertTrue(bd.sortir("VW-987-XY"));
        assertFalse(bd.sortir("VW-987-XY"));
    }

    @Test
    @DisplayName("sortir : les anciens stationnements ne sont pas modifiés")
    void sortirHistorique() throws SQLException {
        int avant = entier("SELECT COUNT(*) FROM Stationnement WHERE immatriculation = 'CD-222-EF' "
                + "AND dateHeureSortie = '2026-09-30 08:12'");
        assertTrue(bd.sortir("CD-222-EF"));
        int apres = entier("SELECT COUNT(*) FROM Stationnement WHERE immatriculation = 'CD-222-EF' "
                + "AND dateHeureSortie = '2026-09-30 08:12'");
        assertEquals(avant, apres, "l'UPDATE a touché un stationnement déjà terminé");
    }

    // ------------------------------------------------------------ creerIncident

    @Test
    @DisplayName("creerIncident : renvoie 57 puis 58, et tout est enregistré")
    void incidentCree() throws SQLException {
        int n1 = bd.creerIncident("sortie sans entree", "AB-123-CD", "SORTIE-1");
        int n2 = bd.creerIncident("passage en force", null, "ENTREE-2");
        assertEquals(57, n1, "le jeu de données s'arrête à l'incident 56");
        assertEquals(58, n2);

        try (Statement st = verif.createStatement();
             ResultSet rs = st.executeQuery("SELECT typeIncident, plaqueLue, idBorne, incidentResolu "
                     + "FROM Incident WHERE idIncident = 57")) {
            assertTrue(rs.next(), "l'incident 57 n'existe pas en base");
            assertEquals("sortie sans entree", rs.getString(1));
            assertEquals("AB-123-CD", rs.getString(2));
            assertEquals("SORTIE-1", rs.getString(3));
            assertFalse(rs.getBoolean(4), "un nouvel incident doit être non résolu");
        }
        assertEquals(1, entier("SELECT COUNT(*) FROM Incident WHERE idIncident = 58 AND plaqueLue IS NULL"),
                "sans plaque, plaqueLue doit être NULL (et pas le texte 'null')");
    }

    @Test
    @DisplayName("creerIncident : type inconnu de la base -> SQLException")
    void incidentTypeInvalide() {
        assertThrows(SQLException.class, () -> bd.creerIncident("panne de courant", null, "ENTREE-1"));
    }

    // ------------------------------------------------------------ getPlaces

    @Test
    @DisplayName("getPlaces : 120 places - 6 voitures = 114")
    void places() throws SQLException {
        assertEquals(114, bd.getPlaces(1));
    }

    @Test
    @DisplayName("getPlaces : suit les entrées et les sorties")
    void placesSuivi() throws SQLException {
        assertTrue(bd.entrer("AB-123-CD", 1));
        assertEquals(113, bd.getPlaces(1));
        assertTrue(bd.sortir("AB-123-CD"));
        assertTrue(bd.sortir("VW-987-XY"));
        assertEquals(115, bd.getPlaces(1));
    }

    @Test
    @DisplayName("getPlaces : parking complet -> 0")
    void placesComplet() throws SQLException {
        modifier("UPDATE Parking SET nbPlacesTotal = 6 WHERE idParking = 1");
        assertEquals(0, bd.getPlaces(1));
    }
}
