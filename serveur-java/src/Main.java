import java.sql.*;

public class Main {
    public static void main(String[] args) {
        String url = "jdbc:postgresql://localhost:5432/parking";
        try (Connection connection = DriverManager.getConnection(url, "yas", "")) {
            System.out.println("Connecté à la base");
            PreparedStatement ps = connection.prepareStatement("SELECT COUNT(*) FROM Stationnement");
            ResultSet rs = ps.executeQuery();
            if (rs.next()) {
                System.out.println("Stationnements : " + rs.getInt(1) + " (attendu : 21)");
            }
        } catch (SQLException e) {
            System.err.println(e.getMessage());
            System.exit(1);
        }
    }
}