package com.olzmedia.scraper;

import java.text.SimpleDateFormat;
import java.util.ArrayDeque;
import java.util.Date;
import java.util.Iterator;
import java.util.Locale;

/** Estado en vivo que la pantalla principal lee cada segundo. */
final class Live {
    private Live() {}

    static volatile String status = "Detenido";
    static volatile String detail = "";
    static volatile boolean connected = false;
    static volatile boolean working = false;
    static volatile int foundJob = 0;
    static volatile int foundToday = 0;
    /** Google pidió verificación y la página quedó abierta para resolverla a mano. */
    static volatile boolean captcha = false;
    /** El usuario dijo que ya la resolvió: se avisa a WordPress en la próxima consulta. */
    static volatile boolean unblocked = false;
    /** Contactos para hoy según WordPress (-1 = aún no se sabe). */
    static volatile int todayCount = -1;
    /** Conversaciones con respuestas sin leer. */
    static volatile int unread = 0;
    /** Última vez que el navegador dio señales de vida (para detectar si se trabó). */
    static volatile long lastBeat = 0;

    static void beat() {
        lastBeat = System.currentTimeMillis();
    }

    private static final ArrayDeque<String> LOG = new ArrayDeque<>();
    private static final SimpleDateFormat TIME = new SimpleDateFormat("HH:mm:ss", Locale.US);

    static synchronized void log(String line) {
        LOG.addFirst(TIME.format(new Date()) + "  " + line);
        while (LOG.size() > 120) {
            LOG.removeLast();
        }
    }

    static synchronized String logText() {
        StringBuilder b = new StringBuilder();
        Iterator<String> it = LOG.iterator();
        int n = 0;
        while (it.hasNext() && n++ < 60) {
            b.append(it.next()).append('\n');
        }
        return b.toString();
    }
}
