import java.util.HashMap;

public class Messages {

    private final String message;
    private HashMap<String,String> options;
    private final String command;


    public Messages(String message) throws ProtocoleException{
        this.message = message;
        options = new HashMap<String,String>();
        String[] line = message.split(" ",-1);
        command = line[0];
        int i = 1;
        while(i<line.length){
            String[] opt =  line[i].split("=",2);
            if (opt.length != 2 || options.containsKey(opt[0])) {
                throw new ProtocoleException("syntaxe");
            }
            options.put(opt[0],opt[1]);
            i++;
        }
        if(command==null || command.isEmpty()){
            throw new ProtocoleException("syntaxe");
        }
        if (options.containsKey("") || options.containsValue("")) {
            throw new ProtocoleException("syntaxe");
        }

    }

    public String getCommand() {
        return command;
    }

    public int getNbParam(){
        return options.size();
    }

    public String getOptions(String cle) throws ProtocoleException{
        if(options.get(cle)==null){
            throw new ProtocoleException("syntaxe");
        }
        return options.get(cle);
    }

    public String getMessage(){
        return this.message;
    }
}
