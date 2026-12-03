package com.olzmedia.scraper;

import android.content.Context;
import android.content.SharedPreferences;

/** Datos guardados en el teléfono: dirección de la web, clave y opciones. */
final class Prefs {
    private Prefs() {}

    static SharedPreferences get(Context c) {
        return c.getApplicationContext().getSharedPreferences("olz", Context.MODE_PRIVATE);
    }

    static String site(Context c) { return get(c).getString("site", ""); }
    static String key(Context c) { return get(c).getString("key", ""); }
    static boolean enabled(Context c) { return get(c).getBoolean("enabled", false); }
    static boolean keepScreen(Context c) { return get(c).getBoolean("keep_screen", false); }
    static boolean showBrowser(Context c) { return get(c).getBoolean("show_browser", true); }
    /** 0 = /wp-json/..., 1 = ?rest_route=... (webs sin enlaces permanentes). */
    static int restMode(Context c) { return get(c).getInt("rest_mode", 0); }

    static void save(Context c, String site, String key) {
        get(c).edit().putString("site", site).putString("key", key).putInt("rest_mode", 0).apply();
    }

    static void setEnabled(Context c, boolean on) { get(c).edit().putBoolean("enabled", on).apply(); }
    static void setKeepScreen(Context c, boolean on) { get(c).edit().putBoolean("keep_screen", on).apply(); }
    static void setShowBrowser(Context c, boolean on) { get(c).edit().putBoolean("show_browser", on).apply(); }
    static void setRestMode(Context c, int mode) { get(c).edit().putInt("rest_mode", mode).apply(); }

    /** Normaliza lo que escribe el usuario: quita espacios, barras finales y /wp-admin. */
    static String cleanSite(String s) {
        s = s == null ? "" : s.trim();
        if (!s.isEmpty() && !s.startsWith("http://") && !s.startsWith("https://")) {
            s = "https://" + s;
        }
        s = s.replaceAll("/wp-admin.*$", "").replaceAll("/+$", "");
        return s;
    }
}
