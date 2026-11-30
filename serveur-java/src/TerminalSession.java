import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.io.PrintWriter;
import java.net.Socket;
import java.sql.SQLException;
import java.util.logging.Logger;


public class TerminalSession implements Runnable {

    private static final Logger LOG = Logger.getLogger("parking");
    private final Socket socket;
    private PrintWriter out;
    private static final String PLAQUE_FORMAT = "(?!SS|WW)[A-HJ-NP-TV-Z]{2}-(?!000)[0-9]{3}-(?!SS)[A-HJ-NP-TV-Z]{2}";
    private String sens = null;
    private int idParking;
    private String idBorne;


    public TerminalSession(Socket socket) {
        this.socket = socket;
    }

    private void repondre(String reponse) {
        out.println(reponse);
        LOG.info("[" + idBorne + "] -> " + reponse);
    }

    private static String lireLigne(BufferedReader in) throws IOException, ProtocoleException {
        StringBuilder ligne = new StringBuilder();
        int c = in.read();
        if (c == -1) {
            return null;
        }
        while (c != -1 && c != '\n') {
            if (ligne.length() >= 256) {
                while (c != -1 && c != '\n') {
                    c = in.read();
                }
                throw new ProtocoleException("ligne_trop_longue");
            }
            if (c != '\r') {
                ligne.append((char) c);
            }
            c = in.read();
        }
        return ligne.toString();
    }

    public void run() {
        ParkingBD parking = null;
        try{
            socket.setSoTimeout(30000);
            BufferedReader in = new BufferedReader(new InputStreamReader(socket.getInputStream()));
            out = new PrintWriter(socket.getOutputStream(), true);
            parking = new ParkingBD();
            boolean fin = false;
            while(!fin){
                try {
                    String line = lireLigne(in);
                    if (line==null) {
                        fin = true;
                    } else {
                        LOG.info("[" + idBorne + "] <- " + line);
                        Messages msg = new Messages(line);
                        switch (msg.getCommand()) {
                            case "BORNE" :
                                if(msg.getNbParam()==1){
                                    if(msg.getOptions("id")==null){
                                        throw new ProtocoleException("syntaxe");
                                    }
                                    idBorne = msg.getOptions("id");
                                    idParking = parking.parkingBorne(idBorne);
                                    sens = parking.sensBorne(idBorne);
                                    if(sens==null){
                                        throw new ProtocoleException("borne_inconnue");
                                    }
                                    repondre("OK sens=" + sens);
                                    break;
                                }
                                throw new ProtocoleException("syntaxe");
                            case "ENTREE" :
                                if(sens==null){
                                    throw new ProtocoleException("borne_non_identifiee");
                                }
                                if(sens.equals("E")){
                                    if(msg.getNbParam()!= 1){
                                        throw new ProtocoleException("syntaxe");
                                    }
                                    String immat = msg.getOptions("immat");
                                    if(!immat.matches(PLAQUE_FORMAT)){
                                        throw new ProtocoleException("plaque_invalide");
                                    }
                                    if (parking.estPresent(immat)) {
                                        throw new ProtocoleException("deja_present");
                                    }
                                    if (!parking.estCouvert(immat)) {
                                        repondre("REFUS motif=non_abonne");
                                    } else if (!parking.aAbonnementValide(immat)) {
                                        repondre("REFUS motif=abonnement_expire");
                                    } else if (!parking.entrer(immat, idParking)) {
                                        repondre("REFUS motif=complet");
                                    }
                                    else{
                                        repondre("OUVRE");
                                    }
                                    break;
                                }
                                throw new ProtocoleException("commande_refusee");
                            case "SORTIE" :
                                if(sens==null){
                                    throw new ProtocoleException("borne_non_identifiee");
                                }
                                if(!sens.equals("S")){
                                    throw new ProtocoleException("commande_refusee");
                                }
                                if(msg.getNbParam()!=1){
                                    throw new ProtocoleException("syntaxe");
                                }
                                String immatriculation = msg.getOptions("immat");
                                if(!msg.getOptions("immat").matches(PLAQUE_FORMAT)) {
                                    repondre("OUVRE incident=" + parking.creerIncident("plaque illisible", immatriculation, idBorne));
                                }
                                else if(!parking.sortir(immatriculation)) {
                                    repondre("OUVRE incident="+parking.creerIncident("sortie sans entree", immatriculation, idBorne));
                                }
                                else{
                                    repondre("OUVRE");
                                }
                                break;
                            case "BYE":
                                if(msg.getNbParam()>= 1 ){
                                    throw new ProtocoleException("syntaxe");
                                }
                                repondre("OK");
                                fin = true;
                                break;
                            case "PLACES" :
                                if(sens==null){
                                    throw new ProtocoleException("borne_non_identifiee");
                                }
                                else if(sens.equals("S")){
                                    throw new ProtocoleException("commande_refusee");
                                }
                                else if(msg.getNbParam()!= 0){
                                    throw new ProtocoleException("syntaxe");
                                }
                                repondre("OK libres=" + parking.getPlaces(idParking));
                                break;
                            case "INCIDENT" :
                                if(sens==null){
                                    throw new ProtocoleException("borne_non_identifiee");
                                }
                                String immat = null;
                                if(msg.getNbParam()==2){
                                    immat = msg.getOptions("immat");
                                    if (!immat.matches("[A-Za-z0-9-]{1,15}")) {
                                        throw new ProtocoleException("plaque_invalide");
                                    }
                                }
                                else if(msg.getNbParam()!=1){
                                    throw new ProtocoleException("syntaxe");
                                }

                                if(msg.getOptions("type").equals("ILLISIBLE")){
                                    repondre("OK incident=" +  parking.creerIncident("plaque illisible",immat,idBorne));

                                }
                                else if(msg.getOptions("type").equals("FORCE")){
                                    repondre("OK incident=" + parking.creerIncident("passage en force", immat,idBorne ));
                                }
                                else{
                                    throw new ProtocoleException("type_inconnu");
                                }
                                break;
                            default:
                                throw new ProtocoleException("commande_inconnue");
                        }
                    }
                }
                catch (ProtocoleException e){
                    repondre("ERR motif=" + e.getMotif());
                }
                catch (SQLException e) {
                    LOG.severe("Erreur SQL : " + e.getMessage());
                    repondre("ERR motif=erreur_serveur");
                }
            }
            LOG.info("[" + idBorne + "] Client Disconnected");
        }
        catch (IOException e){
            LOG.warning("ERROR : " + e.getMessage());
        }
        catch (SQLException e){
            LOG.severe("SQL Erreur : " + e.getMessage());
        }
        finally {
            try {
                if (parking != null) {
                    parking.close();
                }
                socket.close();
            }
            catch (IOException | SQLException e) {
                LOG.warning("Fermeture : " + e.getMessage());
            }
        }
    }


}