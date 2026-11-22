import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.io.PrintWriter;
import java.net.Socket;
import java.sql.SQLException;


public class TerminalSession implements Runnable {

    private final Socket socket;
    private static final String PLAQUE_FORMAT = "(?!SS|WW)[A-HJ-NP-TV-Z]{2}-(?!000)[0-9]{3}-(?!SS)[A-HJ-NP-TV-Z]{2}";
    private String sens = null;
    private int idParking;
    private String idBorne;


    public TerminalSession(Socket socket) {
        this.socket = socket;
    }

    public void run() {
        try{
            BufferedReader in = new BufferedReader(new InputStreamReader(socket.getInputStream()));
            PrintWriter out = new PrintWriter(socket.getOutputStream(), true);
            ParkingBD parking = new ParkingBD();
            boolean fin = false;
            while(!fin){
                try {
                    String line = in.readLine();
                    if (line==null) {
                        fin = true;
                    } else {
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
                                    out.println("OK sens=" + sens);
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
                                        out.println("REFUS motif=non_abonne");
                                    } else if (!parking.aAbonnementValide(immat)) {
                                        out.println("REFUS motif=abonnement_expire");
                                    } else if (!parking.entrer(immat, idParking)) {
                                        out.println("REFUS motif=complet");
                                    }
                                    else{
                                        out.println("OUVRE");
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
                                    out.println("OUVRE incident=" + parking.creerIncident("plaque illisible", immatriculation, idBorne));
                                }
                                else if(!parking.sortir(immatriculation)) {
                                    out.println("OUVRE incident="+parking.creerIncident("sortie sans entree", immatriculation, idBorne));
                                }
                                else{
                                    out.println("OUVRE");
                                }
                                break;
                            case "BYE":
                                if(msg.getNbParam()>= 1 ){
                                    throw new ProtocoleException("syntaxe");
                                }
                                out.println("OK");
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
                                out.println("OK libres=" + parking.getPlaces(idParking));
                                break;
                            case "INCIDENT" :
                                if(sens==null){
                                    throw new ProtocoleException("borne_non_identifiee");
                                }
                                String immat = null;
                                if(msg.getNbParam()==2){
                                    immat = msg.getOptions("immat");
                                }
                                else if(msg.getNbParam()!=1){
                                    throw new ProtocoleException("syntaxe");
                                }

                                if(msg.getOptions("type").equals("ILLISIBLE")){
                                    out.println("OK incident=" +  parking.creerIncident("plaque illisible",immat,idBorne));

                                }
                                else if(msg.getOptions("type").equals("FORCE")){
                                    out.println("OK incident=" + parking.creerIncident("passage en force", immat,idBorne ));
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
                    out.println("ERR motif=" + e.getMotif());
                }
                catch (SQLException e) {
                    System.err.println("Erreur SQL : " + e.getMessage());
                    out.println("ERR motif=erreur_serveur");
                }
            }
            System.out.println("Client Disconnected");
            parking.close();
            in.close();
        }
        catch (IOException e){
            System.err.println(" ERROR : "+ e.getMessage());
        }
        catch (SQLException e){
            System.err.println("SQL Erreur : "+ e.getMessage());
        }
    }


}
