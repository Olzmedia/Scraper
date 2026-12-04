package com.olzmedia.scraper;

import android.app.Activity;
import android.content.Context;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Handler;
import android.os.Looper;
import android.util.TypedValue;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONObject;

/** Colores, piezas de interfaz y llamadas a WordPress compartidas por todas las pantallas. */
final class Ui {
    private Ui() {}

    static final int BG = Color.parseColor("#0A0B0F");
    static final int CARD = Color.parseColor("#14161D");
    static final int CARD2 = Color.parseColor("#1C1F29");
    static final int LINE = Color.parseColor("#232634");
    static final int TEXT = Color.parseColor("#E8EAF0");
    static final int MUTED = Color.parseColor("#8A90A2");
    static final int YELLOW = Color.parseColor("#F6C200");
    static final int CYAN = Color.parseColor("#00D4D4");
    static final int GREEN = Color.parseColor("#25D366");
    static final int OK = Color.parseColor("#3FD48F");
    static final int RED = Color.parseColor("#FF7A6E");

    static final Handler MAIN = new Handler(Looper.getMainLooper());

    interface Ok {
        void run(JSONObject r);
    }

    interface Fail {
        void run(String error);
    }

    /** POST a /mobile/{path} en otro hilo; el resultado vuelve al hilo principal. */
    static void api(Context c, String path, JSONObject body, Ok ok, Fail fail) {
        new Thread(() -> {
            try {
                JSONObject r = Api.post(c, path, body == null ? new JSONObject() : body, 60000);
                MAIN.post(() -> ok.run(r));
            } catch (Exception e) {
                String m = e.getMessage() == null ? e.getClass().getSimpleName() : e.getMessage();
                MAIN.post(() -> fail.run(m));
            }
        }).start();
    }

    static JSONObject json(Object... kv) {
        JSONObject o = new JSONObject();
        try {
            for (int i = 0; i + 1 < kv.length; i += 2) {
                o.put(String.valueOf(kv[i]), kv[i + 1]);
            }
        } catch (Exception ignored) {
            // Claves fijas.
        }
        return o;
    }

    static int dp(Context c, float v) {
        return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, c.getResources().getDisplayMetrics());
    }

    static GradientDrawable round(Context c, int color, int radiusDp, int strokeColor) {
        GradientDrawable g = new GradientDrawable();
        g.setColor(color);
        g.setCornerRadius(dp(c, radiusDp));
        if (strokeColor != 0) {
            g.setStroke(dp(c, 1), strokeColor);
        }
        return g;
    }

    static TextView label(Context c, String text, int color, float sp) {
        TextView t = new TextView(c);
        t.setText(text);
        t.setTextColor(color);
        t.setTextSize(sp);
        t.setPadding(0, dp(c, 3), 0, dp(c, 3));
        return t;
    }

    static TextView title(Context c, String text, float sp) {
        TextView t = label(c, text, TEXT, sp);
        t.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        return t;
    }

    static LinearLayout card(Context c, LinearLayout parent) {
        LinearLayout k = new LinearLayout(c);
        k.setOrientation(LinearLayout.VERTICAL);
        k.setPadding(dp(c, 16), dp(c, 14), dp(c, 16), dp(c, 14));
        k.setBackground(round(c, CARD, 14, LINE));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(c, 12);
        parent.addView(k, lp);
        return k;
    }

    static Button button(Context c, String text, int bg, int fg) {
        Button b = new Button(c);
        b.setText(text);
        b.setAllCaps(false);
        b.setTextColor(fg);
        b.setTextSize(14);
        b.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        b.setGravity(Gravity.CENTER);
        b.setIncludeFontPadding(false);
        b.setStateListAnimator(null);
        b.setMinWidth(0);
        b.setMinimumWidth(0);
        b.setMinHeight(dp(c, 42));
        b.setMinimumHeight(dp(c, 42));
        b.setPadding(dp(c, 8), dp(c, 4), dp(c, 8), dp(c, 4));
        b.setBackground(round(c, bg, 10, 0));
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(c, 8);
        b.setLayoutParams(lp);
        return b;
    }

    /** Fila de botones del mismo ancho. */
    static LinearLayout row(Context c, View... views) {
        LinearLayout r = new LinearLayout(c);
        r.setOrientation(LinearLayout.HORIZONTAL);
        for (int i = 0; i < views.length; i++) {
            if (views[i] == null) {
                continue;
            }
            LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
            lp.topMargin = dp(c, 8);
            if (r.getChildCount() > 0) {
                lp.leftMargin = dp(c, 8);
            }
            r.addView(views[i], lp);
        }
        return r;
    }

    /** Chip seleccionable (filtros, pestañas pequeñas). */
    static TextView chip(Context c, String text, boolean on) {
        TextView t = new TextView(c);
        t.setText(text);
        t.setTextSize(13);
        t.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        t.setGravity(Gravity.CENTER);
        t.setPadding(dp(c, 14), dp(c, 8), dp(c, 14), dp(c, 8));
        t.setTextColor(on ? Color.BLACK : TEXT);
        t.setBackground(round(c, on ? YELLOW : CARD2, 99, on ? 0 : LINE));
        return t;
    }

    /** Fila de lista tocable: título, subtítulo y valor a la derecha. */
    static LinearLayout listRow(Context c, String title, String sub, String right, int rightColor) {
        LinearLayout r = new LinearLayout(c);
        r.setOrientation(LinearLayout.HORIZONTAL);
        r.setGravity(Gravity.CENTER_VERTICAL);
        r.setPadding(0, dp(c, 10), 0, dp(c, 10));
        LinearLayout l = new LinearLayout(c);
        l.setOrientation(LinearLayout.VERTICAL);
        TextView a = label(c, title, TEXT, 15);
        a.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        a.setPadding(0, 0, 0, 0);
        a.setSingleLine(true);
        a.setEllipsize(android.text.TextUtils.TruncateAt.END);
        l.addView(a);
        if (sub != null && !sub.isEmpty()) {
            TextView b = label(c, sub, MUTED, 13);
            b.setPadding(0, dp(c, 2), 0, 0);
            b.setMaxLines(2);
            b.setEllipsize(android.text.TextUtils.TruncateAt.END);
            l.addView(b);
        }
        r.addView(l, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));
        if (right != null && !right.isEmpty()) {
            TextView t = label(c, right, rightColor, 13);
            t.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
            t.setPadding(dp(c, 10), 0, 0, 0);
            r.addView(t);
        }
        TextView arrow = label(c, "›", MUTED, 20);
        arrow.setPadding(dp(c, 8), 0, 0, 0);
        r.addView(arrow);
        return r;
    }

    static View divider(Context c) {
        View v = new View(c);
        v.setBackgroundColor(LINE);
        v.setLayoutParams(new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, Math.max(1, dp(c, 1) / 2)));
        return v;
    }

    static void open(Activity a, String url) {
        if (url == null || url.isEmpty()) {
            return;
        }
        try {
            a.startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
        } catch (Exception e) {
            toast(a, "No hay una app para abrir esto.");
        }
    }

    static void openProspect(Activity a, int id) {
        a.startActivity(new Intent(a, ProspectActivity.class).putExtra("id", id));
    }

    static void toast(Context c, String s) {
        Toast.makeText(c, s, Toast.LENGTH_LONG).show();
    }
}
