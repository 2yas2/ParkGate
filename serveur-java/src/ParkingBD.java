import java.sql.*;
import java.util.Locale;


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

    public int parkingBorne(String id) throws SQLException {
        PreparedStatement ps = c.prepareStatement("SELECT idparking FROM borne WHERE idborne = ? ;");
        ps.setString(1, id);
        ResultSet rs = ps.executeQuery();
        if(rs.next()){
            return rs.getInt(1);
        }
        return 0;
    }


    public boolean estPresent(String immat) throws SQLException{
        PreparedStatement ps = c.prepareStatement("SELECT dateheuresortie FROM stationnement " +
                "WHERE immatriculation = ? AND dateheuresortie IS NULL ;");
        ps.setString(1, immat);
        ResultSet rs = ps.executeQuery();
        return rs.next();
    }

    public boolean estCouvert(String immat) throws SQLException{
        PreparedStatement ps = c.prepareStatement("SELECT idabonnement FROM couvrir c " +
                "WHERE immatriculation = ? ;");
        ps.setString(1, immat);
        ResultSet rs = ps.executeQuery();
        if(rs.next()){
            return true;
        }
        return false;
    }

    public boolean aAbonnementValide(String immat) throws SQLException{
        PreparedStatement ps = c.prepareStatement("SELECT statutabonnement FROM couvrir c " +
                "JOIN abonnement a ON c.idabonnement = a.idabonnement " +
                "WHERE immatriculation = ? AND CURRENT_DATE BETWEEN a.datedebut AND a.datefin ;");
        ps.setString(1, immat);
        ResultSet rs = ps.executeQuery();
        while(rs.next()){
            if(rs.getString("statutabonnement").equals("actif")){
                return true;
            }
        }
        return false;
    }

    public boolean entrer(String immat,int idparking) throws SQLException{
        try {
            c.setAutoCommit(false);
            PreparedStatement ps1 = c.prepareStatement("SELECT nbplacestotal FROM parking WHERE idparking = ? FOR UPDATE;");
            ps1.setInt(1, idparking);
            PreparedStatement ps2 = c.prepareStatement("SELECT COUNT(*) FROM stationnement WHERE dateheuresortie IS NULL AND idparking = ?;");
            ps2.setInt(1, idparking);
            ResultSet rs1 = ps1.executeQuery();
            ResultSet rs2 = ps2.executeQuery();
            if (rs1.next() && rs2.next()) {
                if (rs2.getInt(1) >= rs1.getInt(1)) {
                    c.rollback();
                    return false;
                }
                PreparedStatement insert = c.prepareStatement("INSERT INTO stationnement (immatriculation,idparking) VALUES " +
                        "(?,?)");
                insert.setString(1, immat);
                insert.setInt(2, idparking);
                insert.execute();
                c.commit();
                return true;
            }
        }
        catch (SQLException ex) {
            c.rollback();
            throw ex;
        }
        finally{
            c.setAutoCommit(true);
        }
        throw new SQLException("parking " + idparking + " introuvable");
    }

    public boolean sortir(String immat) throws SQLException{
        PreparedStatement ps = c.prepareStatement("UPDATE stationnement SET dateheuresortie = now() " +
                "WHERE immatriculation = ? AND dateheuresortie IS NULL");
        ps.setString(1, immat);
        int rs = ps.executeUpdate();
        return rs>0;
    }

    public int creerIncident(String type,String plaque, String idBorne) throws SQLException{
        PreparedStatement ps = c.prepareStatement("INSERT INTO incident (typeincident,plaquelue,idborne) VALUES " +
                "(?,?,?) " +
                "RETURNING idincident;" );
        ps.setString(1, type);
        ps.setString(2, plaque);
        ps.setString(3, idBorne);
        ResultSet rs = ps.executeQuery();
        rs.next();
        return rs.getInt("idincident");
    }

    public int getPlaces(int idParking) throws SQLException{
        PreparedStatement ps1 = c.prepareStatement("SELECT nbplacestotal FROM parking WHERE idparking = ? ;");
        PreparedStatement ps2 = c.prepareStatement("SELECT COUNT(*) AS nbplaceoccupe FROM stationnement WHERE dateheuresortie IS NULL AND idparking = ? ;");
        ps1.setInt(1, idParking);
        ps2.setInt(1,idParking);
        ResultSet rs1 = ps1.executeQuery();
        ResultSet rs2 = ps2.executeQuery();
        if (rs1.next() && rs2.next()) {
            return rs1.getInt("nbplacestotal") -  rs2.getInt("nbplaceoccupe");
        }
        return 0;

    }


    public void close() throws SQLException {
        c.close();
    }
}
