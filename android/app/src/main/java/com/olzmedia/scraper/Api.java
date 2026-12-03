package com.olzmedia.scraper;

import android.content.Context;

import org.json.JSONException;
import org.json.JSONObject;

import java.io.ByteArrayOutputStream;
import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.net.HttpURLConnection;
import java.net.URL;
import java.net.URLEncoder;
import java.nio.charset.StandardCharsets;

/** Conexión con el plugin OLZ Prospectos (rutas /olzp/v1/mobile/...). */
final class Api {
    private Api() {}

    static final class ApiException extends IOException {
        final int code;

        ApiException(int code, String msg) {
            super(msg);
            this.code = code;
        }

        /** Error que no se arregla reintentando el mismo lote (salvo clave, HTTPS o servidor ocupado). */
        boolean permanent() {
            return code >= 400 && code < 500 && code != 401 && code != 403 && code != 404 && code != 408 && code != 429;
        }
    }

    static JSONObject post(Context ctx, String path, JSONObject body, int timeoutMs) throws IOException, JSONException {
        String site = Prefs.site(ctx);
        String key = Prefs.key(ctx);
        if (!site.startsWith("https://")) {
            throw new ApiException(0, "La dirección de la web debe empezar por https://");
        }
        if (!key.matches("[a-f0-9]{64}")) {
            throw new ApiException(0, "Falta la clave del teléfono (64 caracteres).");
        }
        int mode = Prefs.restMode(ctx);
        try {
            return send(url(site, path, mode), key, body, timeoutMs);
        } catch (ApiException e) {
            // Webs sin enlaces permanentes: /wp-json no existe, se usa ?rest_route=.
            if (e.code == 404 && mode == 0) {
                JSONObject r = send(url(site, path, 1), key, body, timeoutMs);
                Prefs.setRestMode(ctx, 1);
                return r;
            }
            throw e;
        }
    }

    private static String url(String site, String path, int mode) throws IOException {
        String route = "/olzp/v1/mobile/" + path;
        if (mode == 1) {
            return site + "/?rest_route=" + URLEncoder.encode(route, "UTF-8");
        }
        return site + "/wp-json" + route;
    }

    private static JSONObject send(String url, String key, JSONObject body, int timeoutMs) throws IOException, JSONException {
        HttpURLConnection c = (HttpURLConnection) new URL(url).openConnection();
        try {
            c.setInstanceFollowRedirects(false);
            c.setConnectTimeout(15000);
            c.setReadTimeout(timeoutMs);
            c.setRequestMethod("POST");
            c.setDoOutput(true);
            c.setRequestProperty("Content-Type", "application/json; charset=utf-8");
            c.setRequestProperty("Accept", "application/json");
            c.setRequestProperty("X-OLZ-Mobile-Key", key);
            c.setRequestProperty("User-Agent", "OLZ-Scraper-Android");
            byte[] out = body.toString().getBytes(StandardCharsets.UTF_8);
            c.setFixedLengthStreamingMode(out.length);
            try (OutputStream os = c.getOutputStream()) {
                os.write(out);
            }
            int code = c.getResponseCode();
            InputStream in = code >= 400 ? c.getErrorStream() : c.getInputStream();
            String text = in == null ? "" : read(in);
            if (code >= 300 && code < 400) {
                throw new ApiException(code, "La web redirige (" + code + "). Revisa que la dirección sea exacta, con https y con o sin www.");
            }
            if (code >= 400) {
                String msg = "Error " + code;
                try {
                    JSONObject e = new JSONObject(text);
                    msg = e.optString("message", msg);
                } catch (JSONException ignored) {
                    // La respuesta no era JSON (firewall o página de error del hosting).
                }
                throw new ApiException(code, msg);
            }
            return new JSONObject(text);
        } finally {
            c.disconnect();
        }
    }

    private static String read(InputStream in) throws IOException {
        ByteArrayOutputStream b = new ByteArrayOutputStream();
        byte[] buf = new byte[8192];
        int n;
        int total = 0;
        while ((n = in.read(buf)) > 0 && total < 1_000_000) {
            b.write(buf, 0, n);
            total += n;
        }
        in.close();
        return b.toString("UTF-8");
    }
}
