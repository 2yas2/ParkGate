import java.sql.*;


public class ParkingBD {
    private Connection c = null;

    public ParkingBD() throws SQLException {
        c = DriverManager.getConnection(Configuration.DATABASE_LINK, Configuration.DATABASE_USER, Configuration.DATABASE_PASSWORD);
    }

    public String sensBorne(String id) throws SQLException {
        PreparedStatement ps = c.prepareStatement("SELECT sensborne FROM borne WHERE idborne = ? ;");
        ps.setString(1, id);
        ResultSet rs = ps.executeQuery();
        String sens = null;
        if(rs.next()){
            sens = rs.getString(1);
            return sens;
        }
        return null;
    }


    public void close() throws SQLException {
        c.close();
    }
}
