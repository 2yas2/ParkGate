import java.io.IOException;
import java.net.ServerSocket;
import java.net.Socket;

public class Server {

    public static void main(String[] args) throws IOException {
        ServerSocket ss = new ServerSocket(5000);
        System.out.println("Server started");
        while(true){
            Socket socket = ss.accept();
            System.out.println("Server connected");
            TerminalSession sb = new TerminalSession(socket);
            Thread thread = new Thread(sb);
            thread.start();
        }
    }
}
