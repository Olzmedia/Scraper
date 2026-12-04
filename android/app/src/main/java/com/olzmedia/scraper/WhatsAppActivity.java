package com.olzmedia.scraper;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.util.TypedValue;
import android.view.View;
import android.view.ViewGroup;
import android.widget.Button;
import android.widget.LinearLayout;
import android.widget.ScrollView;
import android.widget.TextView;
import android.widget.Toast;

import org.json.JSONArray;
import org.json.JSONObject;

/**
 * «WhatsApp de hoy»: negocios sin correo, con el mensaje y el enlace a su diagnóstico ya escritos.
 * Tú tocas «Abrir WhatsApp», lo envías y marcas el resultado. Así WhatsApp no marca tu número.
 */
public class WhatsAppActivity extends Activity {

    private static final int BG = Color.parseColor("#0A0B0F");
    private static final int CARD = Color.parseColor("#14161D");
    private static final int GREEN = Color.parseColor("#25D366");
    private static final int TEXT = Color.parseColor("#E8EAF0");
    private static final int MUTED = Color.parseColor("#8A90A2");
    private static final int YELLOW = Color.parseColor("#F6C200");

    private final Handler main = new Handler(Looper.getMainLooper());
    private LinearLayout list;
    private TextView head;
    private int done;
    private int cap;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(BG);
        getWindow().setNavigationBarColor(BG);
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(BG);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(16), dp(20), dp(16), dp(24));
        scroll.addView(root);
        TextView eyebrow = label("// whatsapp de hoy", Color.parseColor("#00D4D4"), 12);
        root.addView(eyebrow);
        head = label("Cargando…", TEXT, 22);
        head.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        root.addView(head);
        root.addView(label("Toca «Abrir WhatsApp», envía el mensaje y vuelve para marcar cómo te fue. Mándalos de a poco: 20–40 al día es seguro.", MUTED, 14));
        list = new LinearLayout(this);
        list.setOrientation(LinearLayout.VERTICAL);
        root.addView(list);
        setContentView(scroll);
        load();
    }

    private void load() {
        new Thread(() -> {
            try {
                JSONObject r = Api.post(this, "whatsapp", new JSONObject(), 30000);
                main.post(() -> render(r));
            } catch (Exception e) {
                main.post(() -> head.setText("No se pudo cargar: " + e.getMessage()));
            }
        }).start();
    }

    private void render(JSONObject r) {
        list.removeAllViews();
        done = r.optInt("done_today");
        cap = r.optInt("cap");
        JSONArray items = r.optJSONArray("items");
        int n = items == null ? 0 : items.length();
        updateHead(n);
        if (n == 0) {
            list.addView(label(done >= cap && cap > 0 ? "¡Listo por hoy! Ya enviaste " + done + "." : "No hay negocios para WhatsApp ahora. Aparecen cuando el teléfono termina de buscarles el correo y no lo encuentra.", MUTED, 15));
            return;
        }
        for (int i = 0; i < n; i++) {
            JSONObject it = items.optJSONObject(i);
            if (it != null) {
                list.addView(card(it));
            }
        }
    }

    private void updateHead(int pending) {
        head.setText(pending + " para escribir · " + done + "/" + cap + " hoy");
    }

    private View card(JSONObject it) {
        LinearLayout c = new LinearLayout(this);
        c.setOrientation(LinearLayout.VERTICAL);
        c.setPadding(dp(14), dp(12), dp(14), dp(12));
        GradientDrawable g = new GradientDrawable();
        g.setColor(CARD);
        g.setCornerRadius(dp(12));
        g.setStroke(dp(1), Color.parseColor("#232634"));
        c.setBackground(g);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(12);
        c.setLayoutParams(lp);

        TextView name = label(it.optString("name"), TEXT, 17);
        name.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        c.addView(name);
        String rating = it.isNull("rating") ? "" : " · ★ " + it.optDouble("rating") + " (" + it.optInt("reviews") + ")";
        c.addView(label(it.optString("place") + rating, MUTED, 13));
        c.addView(label(it.optString("phone"), Color.parseColor("#00D4D4"), 14));
        TextView msg = label(it.optString("text"), Color.parseColor("#B8BDCB"), 13);
        msg.setMaxLines(4);
        c.addView(msg);

        Button open = button("Abrir WhatsApp", GREEN, Color.WHITE);
        LinearLayout after = new LinearLayout(this);
        after.setOrientation(LinearLayout.HORIZONTAL);
        after.setVisibility(View.GONE);
        Button sent = button("✓ Enviado", YELLOW, Color.BLACK);
        Button skip = button("Saltar", Color.parseColor("#232634"), TEXT);
        Button nowa = button("No tiene WA", Color.parseColor("#232634"), TEXT);
        LinearLayout.LayoutParams w = new LinearLayout.LayoutParams(0, dp(44), 1f);
        w.rightMargin = dp(6);
        after.addView(sent, w);
        after.addView(skip, new LinearLayout.LayoutParams(0, dp(44), 1f));
        LinearLayout.LayoutParams w3 = new LinearLayout.LayoutParams(0, dp(44), 1f);
        w3.leftMargin = dp(6);
        after.addView(nowa, w3);

        open.setOnClickListener(v -> {
            try {
                startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(it.optString("link"))));
                after.setVisibility(View.VISIBLE);
            } catch (Exception e) {
                toast("No se pudo abrir WhatsApp.");
            }
        });
        int id = it.optInt("id");
        sent.setOnClickListener(v -> mark(id, "enviado", c));
        skip.setOnClickListener(v -> mark(id, "saltar", c));
        nowa.setOnClickListener(v -> mark(id, "no_wa", c));
        c.addView(open);
        c.addView(after);
        TextView later = label("Saltar sin abrir", MUTED, 12);
        later.setPadding(0, dp(8), 0, 0);
        later.setOnClickListener(v -> mark(id, "saltar", c));
        c.addView(later);
        return c;
    }

    private void mark(int id, String result, View card) {
        card.setAlpha(0.4f);
        new Thread(() -> {
            try {
                JSONObject b = new JSONObject();
                b.put("id", id);
                b.put("result", result);
                JSONObject r = Api.post(this, "whatsapp_done", b, 30000);
                main.post(() -> {
                    done = r.optInt("done_today", done);
                    list.removeView(card);
                    updateHead(list.getChildCount());
                    if ("enviado".equals(result)) {
                        Live.log("WhatsApp enviado (" + done + " hoy)");
                    }
                    if (list.getChildCount() == 0) {
                        load();
                    }
                });
            } catch (Exception e) {
                main.post(() -> {
                    card.setAlpha(1f);
                    toast("No se pudo guardar: " + e.getMessage());
                });
            }
        }).start();
    }

    private int dp(int v) {
        return (int) TypedValue.applyDimension(TypedValue.COMPLEX_UNIT_DIP, v, getResources().getDisplayMetrics());
    }

    private TextView label(String text, int color, int sp) {
        TextView t = new TextView(this);
        t.setText(text);
        t.setTextColor(color);
        t.setTextSize(sp);
        t.setPadding(0, dp(3), 0, dp(3));
        return t;
    }

    private Button button(String text, int bg, int fg) {
        Button b = new Button(this);
        b.setText(text);
        b.setAllCaps(false);
        b.setTextColor(fg);
        b.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        GradientDrawable g = new GradientDrawable();
        g.setColor(bg);
        g.setCornerRadius(dp(8));
        b.setBackground(g);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(46));
        lp.topMargin = dp(8);
        b.setLayoutParams(lp);
        return b;
    }

    private void toast(String s) {
        Toast.makeText(this, s, Toast.LENGTH_LONG).show();
    }
}
