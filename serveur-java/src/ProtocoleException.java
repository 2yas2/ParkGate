public class ProtocoleException  extends Exception {

    public ProtocoleException(String motif){
        super(motif);
    }

    public String getMotif(){
        return this.getMessage();
    }

}
