package com.olzmedia.scraper;

import android.content.ContentValues;
import android.content.Context;
import android.database.Cursor;
import android.database.sqlite.SQLiteDatabase;
import android.database.sqlite.SQLiteOpenHelper;

import org.json.JSONException;
import org.json.JSONObject;

import java.util.ArrayList;
import java.util.List;

/**
 * Negocios encontrados que aún no llegaron a WordPress. Si no hay internet o la web falla,
 * quedan aquí y se mandan después. Un negocio ya visto (mismo enlace de Maps) no se vuelve a abrir.
 */
final class Queue extends SQLiteOpenHelper {
    /** Una cola por web: lo que se busca para Molivoco no se mezcla con lo de ilpedido u OLZ Media. */
    private static final java.util.Map<String, Queue> BY_SITE = new java.util.HashMap<>();

    static synchronized Queue get(Context c) {
        String site = Prefs.site(c);
        Queue q = BY_SITE.get(site);
        if (q == null) {
            q = new Queue(c.getApplicationContext(), dbName(c, site));
            BY_SITE.put(site, q);
        }
        return q;
    }

    /** La primera web conserva la base de siempre; las demás tienen la suya. */
    private static String dbName(Context c, String site) {
        String main = Prefs.get(c).getString("queue_main", "");
        if (main.isEmpty() && !site.isEmpty()) {
            Prefs.get(c).edit().putString("queue_main", site).apply();
            main = site;
        }
        return main.equals(site) ? "olz_queue.db" : "olz_queue_" + Integer.toHexString(site.hashCode()) + ".db";
    }

    private Queue(Context c, String name) {
        super(c, name, null, 1);
    }

    @Override
    public void onCreate(SQLiteDatabase db) {
        db.execSQL("CREATE TABLE rows (id TEXT PRIMARY KEY, campaign INTEGER NOT NULL DEFAULT 0, payload TEXT NOT NULL, sent INTEGER NOT NULL DEFAULT 0, created INTEGER NOT NULL DEFAULT 0)");
        db.execSQL("CREATE INDEX rows_sent ON rows (sent)");
    }

    @Override
    public void onUpgrade(SQLiteDatabase db, int oldV, int newV) {
        // Sin cambios de esquema todavía.
    }

    /** Clave del negocio: el enlace de Maps sin parámetros. */
    static String idFor(String mapsUrl) {
        String u = mapsUrl == null ? "" : mapsUrl;
        int q = u.indexOf('?');
        if (q > 0) {
            u = u.substring(0, q);
        }
        int d = u.indexOf("/data=");
        if (d > 0) {
            // El identificador estable del lugar va en data=...!1s0x..:0x..
            java.util.regex.Matcher m = java.util.regex.Pattern.compile("!1s(0x[0-9a-f]+:0x[0-9a-f]+)").matcher(u);
            if (m.find()) {
                return m.group(1);
            }
        }
        return u.toLowerCase();
    }

    synchronized boolean known(String mapsUrl) {
        try (Cursor c = getReadableDatabase().rawQuery("SELECT 1 FROM rows WHERE id = ?", new String[]{idFor(mapsUrl)})) {
            return c.moveToFirst();
        }
    }

    synchronized boolean add(int campaign, JSONObject row) {
        ContentValues v = new ContentValues();
        v.put("id", idFor(row.optString("url_maps")));
        v.put("campaign", campaign);
        v.put("payload", row.toString());
        v.put("sent", 0);
        v.put("created", System.currentTimeMillis() / 1000);
        return getWritableDatabase().insertWithOnConflict("rows", null, v, SQLiteDatabase.CONFLICT_IGNORE) != -1;
    }

    static final class Batch {
        int campaign;
        final List<String> ids = new ArrayList<>();
        final List<JSONObject> rows = new ArrayList<>();
    }

    /** Siguiente lote pendiente, todos de la misma campaña. */
    synchronized Batch next(int max) {
        Batch b = new Batch();
        SQLiteDatabase db = getReadableDatabase();
        try (Cursor first = db.rawQuery("SELECT campaign FROM rows WHERE sent = 0 ORDER BY rowid LIMIT 1", null)) {
            if (!first.moveToFirst()) {
                return b;
            }
            b.campaign = first.getInt(0);
        }
        try (Cursor c = db.rawQuery("SELECT id, payload FROM rows WHERE sent = 0 AND campaign = ? ORDER BY rowid LIMIT " + max, new String[]{String.valueOf(b.campaign)})) {
            while (c.moveToNext()) {
                try {
                    b.rows.add(new JSONObject(c.getString(1)));
                    b.ids.add(c.getString(0));
                } catch (JSONException e) {
                    markSent(java.util.Collections.singletonList(c.getString(0)));
                }
            }
        }
        return b;
    }

    synchronized void markSent(List<String> ids) {
        SQLiteDatabase db = getWritableDatabase();
        db.beginTransaction();
        try {
            for (String id : ids) {
                db.execSQL("UPDATE rows SET sent = 1 WHERE id = ?", new Object[]{id});
            }
            db.setTransactionSuccessful();
        } finally {
            db.endTransaction();
        }
    }

    synchronized int pending() {
        try (Cursor c = getReadableDatabase().rawQuery("SELECT COUNT(*) FROM rows WHERE sent = 0", null)) {
            return c.moveToFirst() ? c.getInt(0) : 0;
        }
    }

    synchronized int total() {
        try (Cursor c = getReadableDatabase().rawQuery("SELECT COUNT(*) FROM rows", null)) {
            return c.moveToFirst() ? c.getInt(0) : 0;
        }
    }

    /** Olvida lo ya enviado (para volver a buscar negocios ya vistos). */
    synchronized void clearSent() {
        getWritableDatabase().execSQL("DELETE FROM rows WHERE sent = 1");
    }
}
