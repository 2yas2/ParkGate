import java.io.IOException;
import java.net.BindException;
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

        if (args.length > 1) {
            log.severe("Usage : java Server [port]");
            System.exit(1);
        }

        int port = 5000;
        if (args.length == 1) {
            try {
                port = Integer.parseInt(args[0].trim());
            } catch (NumberFormatException e) {
                log.severe("\"" + args[0] + "\" n'est pas un nombre");
                System.exit(1);
            }
            if (port < 1 || port > 65535) {
                log.severe("Le port doit être entre 1 et 65535");
                System.exit(1);
            }
        }
        ServerSocket ss;
        try {
            ss = new ServerSocket(port);
        } catch (BindException e) {
            log.severe("Port " + port + " inutilisable : " + e.getMessage());
            System.exit(1);
            return;
        }
        log.info("Server started");

        while (true) {
            try {
                Socket socket = ss.accept();
                log.info("Server connected");
                TerminalSession sb = new TerminalSession(socket);
                Thread thread = new Thread(sb);
                thread.start();
            } catch (IOException e) {
                log.warning("Connexion ratée : " + e.getMessage());
            }
        }
    }
}