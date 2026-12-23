import java.lang.reflect.Field;
import java.util.*;

/**
 * Выполняет случайные операции на настоящем java.util.HashMap и печатает раскладку.
 * java --add-opens java.base/java.util=ALL-UNNAMED tests/JavaReference.java > tests/reference.txt
 */
public class JavaReference {
    // Aa/BB и их сочетания имеют одинаковый hashCode; есть кириллица и эмодзи.
    static final String[] SPECIAL = {"Aa", "BB", "AaAa", "BBBB", "AaBB", "BBAa", "AaAaAa", "AaAaBB", "AaBBAa",
        "AaBBBB", "BBAaAa", "BBAaBB", "BBBBAa", "BBBBBB", "ключ", "ёж", "🦊", "polygenelubricants"};

    public static void main(String[] args) throws Exception {
        System.setOut(new java.io.PrintStream(System.out, true, "UTF-8"));
        for (int seed = 0; seed < 40; seed++) {
            Random r = new Random(seed);
            HashMap<String, Integer> map = new HashMap<>(4);
            System.out.println("map");
            for (int op = 0; op < 45; op++) {
                String key = r.nextInt(3) == 0
                    ? SPECIAL[r.nextInt(SPECIAL.length)]
                    : Integer.toString(r.nextInt(40000), 36);
                if (r.nextInt(6) == 0) {
                    System.out.println("remove " + key + " " + map.remove(key) + " " + dump(map));
                } else {
                    System.out.println("put " + key + " " + op + " " + map.put(key, op) + " " + dump(map));
                }
            }
        }
    }

    static String dump(HashMap<String, Integer> map) throws Exception {
        Field tableField = HashMap.class.getDeclaredField("table");
        tableField.setAccessible(true);
        Object[] table = (Object[]) tableField.get(map);
        if (table == null) return "4";
        StringBuilder out = new StringBuilder().append(table.length);
        for (int i = 0; i < table.length; i++) {
            Object node = table[i];
            while (node != null) {
                Map.Entry<?, ?> e = (Map.Entry<?, ?>) node;
                out.append(" ").append(i).append(":").append(e.getKey()).append("=").append(e.getValue());
                Field next = Class.forName("java.util.HashMap$Node").getDeclaredField("next");
                next.setAccessible(true);
                node = next.get(node);
            }
        }
        return out.toString();
    }
}
