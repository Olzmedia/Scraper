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
    /** Último aviso recibido de WordPress (-1 = nunca: no se piden los viejos). */
    /** Buscador para encontrar correos: auto (DuckDuckGo y, si falla, Bing y Google), duckduckgo, google o bing. */
    static String engine(Context c) { return get(c).getString("engine", "auto"); }
    static void setEngine(Context c, String e) { get(c).edit().putString("engine", e).apply(); }
    static int alertSeq(Context c) { return get(c).getInt("alert_seq", -1); }
    static void setAlertSeq(Context c, int seq) { get(c).edit().putInt("alert_seq", seq).apply(); }
    /** Buscar negocios (si está en pausa, la app sigue conectada solo para los avisos). */
    static boolean searchOn(Context c) { return get(c).getBoolean("search_on", true); }
    static void setSearchOn(Context c, boolean on) { get(c).edit().putBoolean("search_on", on).apply(); }

    static void save(Context c, String site, String key) {
        get(c).edit().putString("site", site).putString("key", key).putInt("rest_mode", 0).apply();
        addSite(c, site, key);
    }

    /** Webs guardadas (OLZ Media, Molivoco, ilpedido…): [{site, key}]. La activa es la de site()/key(). */
    static org.json.JSONArray sites(Context c) {
        try {
            org.json.JSONArray a = new org.json.JSONArray(get(c).getString("sites", "[]"));
            if (a.length() == 0 && !site(c).isEmpty() && !key(c).isEmpty()) {
                a.put(new org.json.JSONObject().put("site", site(c)).put("key", key(c)));
                get(c).edit().putString("sites", a.toString()).apply();
            }
            return a;
        } catch (org.json.JSONException e) {
            return new org.json.JSONArray();
        }
    }

    static void addSite(Context c, String site, String key) {
        try {
            org.json.JSONArray a = sites(c);
            org.json.JSONArray out = new org.json.JSONArray();
            boolean found = false;
            for (int i = 0; i < a.length(); i++) {
                org.json.JSONObject o = a.getJSONObject(i);
                if (site.equals(o.optString("site"))) {
                    o.put("key", key);
                    found = true;
                }
                out.put(o);
            }
            if (!found) {
                out.put(new org.json.JSONObject().put("site", site).put("key", key));
            }
            get(c).edit().putString("sites", out.toString()).apply();
        } catch (org.json.JSONException ignored) {
            // Solo texto: no falla.
        }
    }

    static void removeSite(Context c, String site) {
        org.json.JSONArray a = sites(c);
        org.json.JSONArray out = new org.json.JSONArray();
        for (int i = 0; i < a.length(); i++) {
            org.json.JSONObject o = a.optJSONObject(i);
            if (o != null && !site.equals(o.optString("site"))) {
                out.put(o);
            }
        }
        get(c).edit().putString("sites", out.toString()).apply();
    }

    /** Cambia la web activa. Los avisos empiezan de cero para no repetir los de la otra web. */
    static void use(Context c, String site, String key) {
        get(c).edit().putString("site", site).putString("key", key).putInt("rest_mode", 0).putInt("alert_seq", -1).apply();
    }

    /** molivoco.com, ilpedido.com… */
    static String host(String site) {
        return site == null ? "" : site.replaceFirst("^https?://", "").replaceFirst("^www\\.", "").replaceAll("/.*$", "");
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
