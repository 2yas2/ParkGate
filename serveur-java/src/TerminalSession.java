import java.io.BufferedReader;
import java.io.IOException;
import java.io.InputStreamReader;
import java.io.PrintWriter;
import java.net.Socket;

public class TerminalSession implements Runnable {

    private final Socket socket;

    public TerminalSession(Socket socket) {
        this.socket = socket;
    }

    public void run() {
        try{
            BufferedReader in = new BufferedReader(new InputStreamReader(socket.getInputStream()));
            PrintWriter out = new PrintWriter(socket.getOutputStream(), true);
            boolean fin = false;
            while(!fin){
                String line =  in.readLine();
                if(line.equals("null")){
                    fin = true;
                }
                else {
                    switch (line) {
                        case "BYE":
                            out.println("OK");
                            fin = true;
                            break;
                        default:
                            out.println("ERR motif=commande_inconnue");
                            break;
                    }
                }
            }
            System.out.println("Client Disconnected");
            in.close();
        }
        catch (IOException e){
            System.err.println("Message d'erreur : "+ e.getMessage());
        }
    }


}
