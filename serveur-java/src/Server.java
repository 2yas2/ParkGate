import java.io.IOException;
import java.net.ServerSocket;
import java.net.Socket;
import java.util.logging.FileHandler;
import java.util.logging.Logger;
import java.util.logging.SimpleFormatter;

public class Server {

    public static void main(String[] args) throws IOException {
        System.setProperty("java.util.logging.SimpleFormatter.format", "%1$tF %1$tT %4$-7s %5$s%6$s%n");
        Logger log = Logger.getLogger("parking");
        FileHandler fichier = new FileHandler("serveur.log", true);
        fichier.setFormatter(new SimpleFormatter());
        log.addHandler(fichier);

        ServerSocket ss = new ServerSocket(5000);
        log.info("Server started");
        while(true){
            Socket socket = ss.accept();
            log.info("Server connected");
            TerminalSession sb = new TerminalSession(socket);
            Thread thread = new Thread(sb);
            thread.start();
        }
    }
}