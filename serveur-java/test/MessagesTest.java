import org.junit.jupiter.api.DisplayName;
import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.*;

/**
 * Tests unitaires de la classe Messages.
 * Pas de réseau, pas de base : on crée des objets Messages et on vérifie le découpage.
 */
public class MessagesTest {

    /** Vérifie que la ligne est refusée avec le motif "syntaxe". */
    private void verifierSyntaxe(String ligne) {
        ProtocoleException e = assertThrows(ProtocoleException.class,
                () -> new Messages(ligne),
                "la ligne '" + ligne + "' aurait dû être refusée");
        assertEquals("syntaxe", e.getMotif(), "mauvais motif pour '" + ligne + "'");
    }

    // ------------------------------------------------------------ lignes correctes

    @Test
    @DisplayName("Commande seule : BYE")
    void commandeSeule() throws ProtocoleException {
        Messages m = new Messages("BYE");
        assertEquals("BYE", m.getCommand());
        assertEquals(0, m.getNbParam());
    }

    @Test
    @DisplayName("Commande avec un paramètre : ENTREE immat=AB-123-CD")
    void unParametre() throws ProtocoleException {
        Messages m = new Messages("ENTREE immat=AB-123-CD");
        assertEquals("ENTREE", m.getCommand());
        assertEquals(1, m.getNbParam());
        assertEquals("AB-123-CD", m.getOptions("immat"));
    }

    @Test
    @DisplayName("Deux paramètres : INCIDENT type=FORCE immat=AB-12-CD")
    void deuxParametres() throws ProtocoleException {
        Messages m = new Messages("INCIDENT type=FORCE immat=AB-12-CD");
        assertEquals("INCIDENT", m.getCommand());
        assertEquals(2, m.getNbParam());
        assertEquals("FORCE", m.getOptions("type"));
        assertEquals("AB-12-CD", m.getOptions("immat"));
    }

    @Test
    @DisplayName("L'ordre des paramètres n'a pas d'importance")
    void ordreDesParametres() throws ProtocoleException {
        Messages m = new Messages("INCIDENT immat=AB-12-CD type=FORCE");
        assertEquals("FORCE", m.getOptions("type"));
        assertEquals("AB-12-CD", m.getOptions("immat"));
    }

    @Test
    @DisplayName("Le découpage ne corrige pas la casse (bye reste bye)")
    void casseConservee() throws ProtocoleException {
        assertEquals("bye", new Messages("bye").getCommand());
        assertEquals("ab-123-cd", new Messages("ENTREE immat=ab-123-cd").getOptions("immat"));
    }

    @Test
    @DisplayName("Le découpage ne vérifie pas le sens : commande inconnue acceptée ici")
    void commandeInconnueAccepteeParMessages() throws ProtocoleException {
        // c'est TerminalSession qui répondra commande_inconnue, pas Messages
        assertEquals("TOTO", new Messages("TOTO x=1").getCommand());
    }

    @Test
    @DisplayName("Valeur qui contient un = : coupé au premier = seulement")
    void valeurAvecEgal() throws ProtocoleException {
        assertEquals("b=c", new Messages("CMD a=b=c").getOptions("a"));
    }

    @Test
    @DisplayName("getMessage renvoie la ligne d'origine")
    void ligneOrigine() throws ProtocoleException {
        assertEquals("ENTREE immat=AB-123-CD", new Messages("ENTREE immat=AB-123-CD").getMessage());
    }

    // ------------------------------------------------------------ paramètre absent

    @Test
    @DisplayName("getOptions d'un paramètre absent -> syntaxe")
    void parametreAbsent() throws ProtocoleException {
        Messages m = new Messages("ENTREE immat=AB-123-CD");
        ProtocoleException e = assertThrows(ProtocoleException.class, () -> m.getOptions("type"));
        assertEquals("syntaxe", e.getMotif());
    }

    // ------------------------------------------------------------ lignes mal formées

    @Test
    @DisplayName("Ligne vide -> syntaxe")
    void ligneVide() { verifierSyntaxe(""); }

    @Test
    @DisplayName("Un seul espace -> syntaxe")
    void unEspace() { verifierSyntaxe(" "); }

    @Test
    @DisplayName("Espace au début -> syntaxe")
    void espaceDebut() { verifierSyntaxe(" BYE"); }

    @Test
    @DisplayName("Espace à la fin -> syntaxe")
    void espaceFin() { verifierSyntaxe("BYE "); }

    @Test
    @DisplayName("Plusieurs espaces à la fin -> syntaxe")
    void plusieursEspacesFin() { verifierSyntaxe("BYE    "); }

    @Test
    @DisplayName("Deux espaces entre la commande et le paramètre -> syntaxe")
    void deuxEspaces() { verifierSyntaxe("ENTREE  immat=AB-123-CD"); }

    @Test
    @DisplayName("Espace après le dernier paramètre -> syntaxe")
    void espaceApresParametre() { verifierSyntaxe("ENTREE immat=AB-123-CD "); }

    @Test
    @DisplayName("Paramètre sans = -> syntaxe")
    void sansEgal() { verifierSyntaxe("ENTREE AB-123-CD"); }

    @Test
    @DisplayName("Valeur vide (immat=) -> syntaxe")
    void valeurVide() { verifierSyntaxe("ENTREE immat="); }

    @Test
    @DisplayName("Clé vide (=AB-123-CD) -> syntaxe")
    void cleVide() { verifierSyntaxe("ENTREE =AB-123-CD"); }

    @Test
    @DisplayName("= tout seul -> syntaxe")
    void egalSeul() { verifierSyntaxe("ENTREE ="); }

    @Test
    @DisplayName("Paramètre répété -> syntaxe")
    void parametreRepete() { verifierSyntaxe("ENTREE immat=AB-123-CD immat=CD-222-EF"); }

    @Test
    @DisplayName("Paramètre répété avec la même valeur -> syntaxe")
    void parametreRepeteMemeValeur() { verifierSyntaxe("INCIDENT type=FORCE type=FORCE"); }
}
