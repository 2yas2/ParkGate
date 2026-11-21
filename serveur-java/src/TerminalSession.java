import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.io.PrintWriter;
import java.net.Socket;


public class TerminalSession implements Runnable {

    private final Socket socket;
    private static final String PLAQUE_FORMAT = "(?!SS|WW)[A-HJ-NP-TV-Z]{2}-(?!000)[0-9]{3}-(?!SS)[A-HJ-NP-TV-Z]{2}";


    public TerminalSession(Socket socket) {
        this.socket = socket;
    }

    public void run() {
        try{
            BufferedReader in = new BufferedReader(new InputStreamReader(socket.getInputStream()));
            PrintWriter out = new PrintWriter(socket.getOutputStream(), true);
            boolean fin = false;
            while(!fin){
                try {
                    String line = in.readLine();
                    if (line==null) {
                        fin = true;
                    } else {
                        Messages msg = new Messages(line);
                        switch (msg.getCommand()) {
                            case "ENTREE" :
                                if(msg.getNbParam()!= 1){
                                    throw new ProtocoleException("syntaxe");
                                }
                                String immat = msg.getOptions("immat");
                                if(!immat.matches(PLAQUE_FORMAT)){
                                    throw new ProtocoleException("plaque_invalide");
                                }
                                out.println("OK");
                                break;
                            case "BYE":
                                if(msg.getNbParam()>= 1 ){
                                    throw new ProtocoleException("syntaxe");
                                }
                                out.println("OK");
                                fin = true;
                                break;
                            default:
                                throw new ProtocoleException("commande_inconnue");
                        }
                    }
                }
                catch (ProtocoleException e){
                    out.println("ERR motif=" + e.getMotif());
                }
            }
            System.out.println("Client Disconnected");
            in.close();
        }
        catch (IOException e){
            System.err.println(" ERROR : "+ e.getMessage());
        }
    }


}
