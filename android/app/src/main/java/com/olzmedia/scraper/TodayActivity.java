package com.olzmedia.scraper;

import android.app.Activity;
import android.app.AlertDialog;
import android.content.ClipData;
import android.content.ClipboardManager;
import android.text.InputType;
import android.widget.ArrayAdapter;
import android.widget.EditText;
import android.widget.HorizontalScrollView;
import android.widget.Spinner;
import java.text.NumberFormat;
import java.util.Locale;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.graphics.drawable.GradientDrawable;
import android.net.Uri;
import android.os.Bundle;
import android.os.Handler;
import android.os.Looper;
import android.util.TypedValue;
import android.view.Gravity;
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
 * «Contactar hoy»: la misma lista que la página «Hoy» de WordPress.
 * Cada tarjeta dice por qué contactarlo, trae los botones para hacerlo en un toque
 * y, al volver, los botones para marcar cómo te fue.
 */
public class TodayActivity extends Activity {

    private static final int BG = Color.parseColor("#0A0B0F");
    private static final int CARD = Color.parseColor("#14161D");
    private static final int LINE = Color.parseColor("#232634");
    private static final int GREEN = Color.parseColor("#25D366");
    private static final int TEXT = Color.parseColor("#E8EAF0");
    private static final int MUTED = Color.parseColor("#8A90A2");
    private static final int YELLOW = Color.parseColor("#F6C200");
    private static final int RED = Color.parseColor("#FF7A6E");

    private final Handler main = new Handler(Looper.getMainLooper());
    private LinearLayout list;
    private TextView head;
    private JSONArray packages = new JSONArray();
    private TextView undoBar;
    private final Runnable hideUndo = () -> undoBar.setVisibility(View.GONE);
    private static final int CYAN = Color.parseColor("#00D4D4");
    private View screen;
    private long loadedAt;

    @Override
    protected void onCreate(Bundle state) {
        super.onCreate(state);
        getWindow().setStatusBarColor(BG);
        getWindow().setNavigationBarColor(BG);
        ScrollView scroll = new ScrollView(this);
        scroll.setBackgroundColor(BG);
        LinearLayout root = new LinearLayout(this);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setPadding(dp(16), dp(20), dp(16), dp(28));
        scroll.addView(root);
        head = label("Cargando…", TEXT, 26);
        head.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        head.setPadding(0, dp(10), 0, dp(2));
        root.addView(head);
        root.addView(label("En orden: primero los más importantes. Toca el botón verde, habla con él y marca cómo te fue.", MUTED, 14));
        TextView sent = label("📨 Ver los WhatsApp que enviaste ›", CYAN, 14);
        sent.setPadding(0, dp(6), 0, dp(4));
        sent.setOnClickListener(v -> startActivity(new Intent(this, MetricActivity.class).putExtra("metric", "whatsapp").putExtra("period", "today")));
        root.addView(sent);
        undoBar = label("", Color.BLACK, 14);
        undoBar.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        undoBar.setBackground(Ui.round(this, YELLOW, 10, 0));
        undoBar.setPadding(dp(14), dp(12), dp(14), dp(12));
        undoBar.setVisibility(View.GONE);
        LinearLayout.LayoutParams ul = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        ul.topMargin = dp(8);
        root.addView(undoBar, ul);
        list = new LinearLayout(this);
        list.setOrientation(LinearLayout.VERTICAL);
        root.addView(list);
        screen = Nav.wrap(this, scroll, Nav.CONTACT);
        setContentView(screen);
    }

    @Override
    protected void onResume() {
        super.onResume();
        Nav.update(screen);
        // Al volver de WhatsApp no se recarga (para que marques el resultado); sí si pasó un rato.
        if (System.currentTimeMillis() - loadedAt > 120000) {
            load();
        }
    }

    private void load() {
        loadedAt = System.currentTimeMillis();
        new Thread(() -> {
            try {
                JSONObject r = Api.post(this, "today", new JSONObject(), 30000);
                main.post(() -> render(r));
            } catch (Exception e) {
                main.post(() -> {
                    head.setText("Sin conexión");
                    list.removeAllViews();
                    list.addView(label("No se pudo cargar la lista: " + e.getMessage(), MUTED, 15));
                    Button retry = button("Reintentar", LINE, TEXT, 48);
                    retry.setOnClickListener(v -> {
                        head.setText("Cargando…");
                        load();
                    });
                    list.addView(retry);
                });
            }
        }).start();
    }

    private void render(JSONObject r) {
        list.removeAllViews();
        JSONArray pk = r.optJSONArray("packages");
        packages = pk == null ? new JSONArray() : pk;
        JSONArray items = r.optJSONArray("items");
        int n = items == null ? 0 : items.length();
        updateHead(n);
        if (n == 0) {
            empty();
            return;
        }
        for (int i = 0; i < n; i++) {
            JSONObject it = items.optJSONObject(i);
            if (it != null) {
                list.addView(card(it));
            }
        }
    }

    private void empty() {
        TextView t = label("¡Todo al día! 🎉", TEXT, 20);
        t.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        t.setPadding(0, dp(30), 0, dp(4));
        t.setGravity(Gravity.CENTER);
        list.addView(t);
        TextView s = label("Cuando alguien responda, vea su diagnóstico o haya negocios para escribir por WhatsApp, aparecen aquí.", MUTED, 14);
        s.setGravity(Gravity.CENTER);
        list.addView(s);
    }

    private void updateHead(int n) {
        head.setText(n == 0 ? "Hoy: nada pendiente" : n + (n == 1 ? " contacto para hoy" : " contactos para hoy"));
        Live.todayCount = n;
        Nav.update(screen);
    }

    private View card(JSONObject it) {
        int color;
        try {
            color = Color.parseColor(it.optString("color", "#F6C200"));
        } catch (Exception e) {
            color = YELLOW;
        }
        LinearLayout outer = new LinearLayout(this);
        outer.setOrientation(LinearLayout.HORIZONTAL);
        GradientDrawable g = new GradientDrawable();
        g.setColor(CARD);
        g.setCornerRadius(dp(14));
        g.setStroke(dp(1), LINE);
        outer.setBackground(g);
        LinearLayout.LayoutParams olp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        olp.topMargin = dp(14);
        outer.setLayoutParams(olp);
        View bar = new View(this);
        GradientDrawable bg = new GradientDrawable();
        bg.setColor(color);
        bg.setCornerRadius(dp(14));
        bar.setBackground(bg);
        outer.addView(bar, new LinearLayout.LayoutParams(dp(5), ViewGroup.LayoutParams.MATCH_PARENT));

        LinearLayout c = new LinearLayout(this);
        c.setOrientation(LinearLayout.VERTICAL);
        c.setPadding(dp(14), dp(12), dp(14), dp(14));
        outer.addView(c, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));

        TextView kind = label(it.optString("label").toUpperCase(), color, 11);
        kind.setTypeface(Typeface.MONOSPACE, Typeface.BOLD);
        c.addView(kind);
        TextView name = label(it.optString("name") + "  ›", TEXT, 19);
        name.setTypeface(Typeface.DEFAULT, Typeface.BOLD);
        int pid = it.optInt("id");
        name.setOnClickListener(v -> Ui.openProspect(this, pid));
        c.addView(name);
        String place = it.optString("place");
        String phone = it.optString("phone");
        String sub = place + (phone.isEmpty() ? "" : (place.isEmpty() ? "" : " · ") + phone);
        if (!sub.isEmpty()) {
            c.addView(label(sub, MUTED, 13));
        }
        String reason = it.optString("reason");
        if (!reason.isEmpty()) {
            TextView why = label(reason, TEXT, 14);
            GradientDrawable wg = new GradientDrawable();
            wg.setColor(Color.parseColor("#1C1F29"));
            wg.setCornerRadius(dp(8));
            why.setBackground(wg);
            why.setPadding(dp(10), dp(8), dp(10), dp(8));
            LinearLayout.LayoutParams wl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
            wl.topMargin = dp(6);
            c.addView(why, wl);
        }

        // Cómo contactarlo
        TextView ask = label("¿Cómo te fue?", MUTED, 13);
        boolean isWa = "whatsapp".equals(it.optString("kind"));
        String wa = it.optString("wa");
        String tel = it.optString("tel");
        String mail = it.optString("mailto");
        LinearLayout row = new LinearLayout(this);
        row.setOrientation(LinearLayout.HORIZONTAL);
        int cid = it.optInt("id");
        if (!wa.isEmpty()) {
            Button b = button("WhatsApp", GREEN, Color.WHITE, 40);
            b.setOnClickListener(v -> {
                open(wa, outer, ask);
                if (isWa) {
                    waSent(cid, it.optString("name"), outer);
                } else {
                    waLog(cid, it.optString("label"));
                }
            });
            row.addView(b, weight(false));
        }
        if (!tel.isEmpty() && !isWa) {
            Button b = button("Llamar", LINE, TEXT, 40);
            b.setOnClickListener(v -> open(tel, outer, ask));
            row.addView(b, weight(row.getChildCount() > 0));
        }
        if (!mail.isEmpty() && !isWa) {
            Button b = button("Correo", LINE, TEXT, 40);
            b.setOnClickListener(v -> open(mail, outer, ask));
            row.addView(b, weight(row.getChildCount() > 0));
        }
        if (row.getChildCount() > 0) {
            c.addView(row);
        }
        // Respuestas rápidas: un toque y sale por WhatsApp o por correo
        JSONArray replies = it.optJSONArray("replies");
        if (replies != null && replies.length() > 0) {
            TextView rq = label("Responder rápido", MUTED, 13);
            rq.setPadding(0, dp(12), 0, 0);
            c.addView(rq);
            HorizontalScrollView hs = new HorizontalScrollView(this);
            hs.setHorizontalScrollBarEnabled(false);
            LinearLayout chips = new LinearLayout(this);
            chips.setOrientation(LinearLayout.HORIZONTAL);
            hs.addView(chips);
            for (int i = 0; i < replies.length(); i++) {
                JSONObject rp = replies.optJSONObject(i);
                if (rp == null) {
                    continue;
                }
                Button chip = button(rp.optString("label"), Color.parseColor("#1C1F29"), TEXT, 36);
                chip.setTextSize(13);
                chip.setPadding(dp(14), 0, dp(14), 0);
                LinearLayout.LayoutParams cl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.WRAP_CONTENT, ViewGroup.LayoutParams.WRAP_CONTENT);
                cl.topMargin = dp(6);
                cl.rightMargin = dp(6);
                chip.setOnClickListener(v -> replyDialog(it, rp, outer, ask));
                chips.addView(chip, cl);
            }
            c.addView(hs);
        }
        if (it.optBoolean("propose") && packages.length() > 0) {
            Button pb = button(it.optString("proposal").isEmpty() ? "Crear propuesta" : "Nueva propuesta", Color.parseColor("#2A2410"), YELLOW, 40);
            pb.setOnClickListener(v -> proposalDialog(it, outer, ask));
            c.addView(pb);
        }
        String prop = it.optString("proposal");
        if (!prop.isEmpty()) {
            TextView pv = label("Ver su propuesta ›", YELLOW, 13);
            pv.setPadding(0, dp(10), 0, dp(2));
            pv.setOnClickListener(v -> open(prop, null, null));
            c.addView(pv);
        }
        String audit = it.optString("audit");
        if (!audit.isEmpty()) {
            TextView diag = label("Ver su diagnóstico ›", Color.parseColor("#00D4D4"), 13);
            diag.setPadding(0, dp(10), 0, dp(2));
            diag.setOnClickListener(v -> open(audit, null, null));
            c.addView(diag);
        }

        // Cómo te fue
        View sep = new View(this);
        sep.setBackgroundColor(LINE);
        LinearLayout.LayoutParams sl = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, dp(1));
        sl.topMargin = dp(12);
        sl.bottomMargin = dp(4);
        c.addView(sep, sl);
        c.addView(ask);
        LinearLayout res = new LinearLayout(this);
        res.setOrientation(LinearLayout.HORIZONTAL);
        JSONArray acts = it.optJSONArray("actions");
        int id = it.optInt("id");
        for (int i = 0; acts != null && i < acts.length(); i++) {
            JSONObject a = acts.optJSONObject(i);
            if (a == null) {
                continue;
            }
            String style = a.optString("style");
            int bgc = "main".equals(style) ? YELLOW : LINE;
            int fg = "main".equals(style) ? Color.BLACK : ("bad".equals(style) ? RED : TEXT);
            Button b = button(a.optString("label"), bgc, fg, 40);
            b.setTextSize(13);
            b.setMaxLines(2);
            String key = a.optString("key");
            b.setOnClickListener(v -> mark(id, key, outer, ask));
            res.addView(b, weight(i > 0));
        }
        c.addView(res);
        return outer;
    }

    private LinearLayout.LayoutParams weight(boolean gap) {
        LinearLayout.LayoutParams w = new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f);
        w.topMargin = dp(8);
        if (gap) {
            w.leftMargin = dp(6);
        }
        return w;
    }

    private void open(String url, View card, TextView ask) {
        try {
            startActivity(new Intent(Intent.ACTION_VIEW, Uri.parse(url)));
            if (card != null) {
                GradientDrawable g = (GradientDrawable) card.getBackground();
                g.setStroke(dp(2), YELLOW);
                ask.setText("¿Cómo te fue? Marca el resultado 👇");
                ask.setTextColor(YELLOW);
            }
        } catch (Exception e) {
            toast("No hay una app para abrir esto.");
        }
    }

    private void mark(int id, String action, View card, TextView ask) {
        card.setAlpha(0.4f);
        card.setEnabled(false);
        new Thread(() -> {
            try {
                JSONObject b = new JSONObject();
                b.put("id", id);
                b.put("action", action);
                Api.post(this, "today_action", b, 30000);
                main.post(() -> removeCard(card));
            } catch (Exception e) {
                main.post(() -> {
                    card.setAlpha(1f);
                    ask.setText("No se pudo guardar: " + e.getMessage() + ". Intenta de nuevo.");
                    ask.setTextColor(RED);
                });
            }
        }).start();
    }

    /** WhatsApp a alguien que ya estaba en la lista: queda en «WhatsApp enviados». */
    private void waLog(int id, String why) {
        Ui.api(this, "contact", Ui.json("op", "wa_log", "id", id, "why", why), r -> { }, e -> { });
    }

    /** Primer mensaje por WhatsApp: se marca como enviado al tocar el botón (con opción de deshacer). */
    private void waSent(int id, String name, View card) {
        Ui.api(this, "today_action", Ui.json("id", id, "action", "wa_enviado"), r -> {
            removeCard(card);
            undoBar.setText("✓ WhatsApp a " + name + " marcado como enviado.   DESHACER");
            undoBar.setVisibility(View.VISIBLE);
            undoBar.setOnClickListener(v -> {
                undoBar.setVisibility(View.GONE);
                Ui.api(this, "contact", Ui.json("op", "wa_undo", "id", id), rr -> {
                    Ui.toast(this, "Listo: " + name + " volvió a la lista.");
                    load();
                }, e -> Ui.toast(this, "No se pudo deshacer: " + e));
            });
            main.removeCallbacks(hideUndo);
            main.postDelayed(hideUndo, 10000);
        }, e -> Ui.toast(this, "No se pudo marcar: " + e));
    }

    private void removeCard(View card) {
        if (card.getParent() != list) {
            return;
        }
        list.removeView(card);
        int left = list.getChildCount();
        updateHead(left);
        if (left == 0) {
            head.setText("Cargando…");
            load();
        }
    }

    private AlertDialog.Builder dialog() {
        return new AlertDialog.Builder(this, android.R.style.Theme_DeviceDefault_Dialog_Alert);
    }

    /** Acción de contacto en WordPress (responder, crear propuesta, enviarla por correo). */
    private interface Done {
        void run(JSONObject r);
    }

    private void contact(JSONObject body, View card, TextView ask, Done done) {
        card.setAlpha(0.5f);
        new Thread(() -> {
            try {
                JSONObject r = Api.post(this, "contact", body, 45000);
                main.post(() -> {
                    card.setAlpha(1f);
                    done.run(r);
                });
            } catch (Exception e) {
                main.post(() -> {
                    card.setAlpha(1f);
                    ask.setText("No se pudo: " + e.getMessage());
                    ask.setTextColor(RED);
                });
            }
        }).start();
    }

    private void replyDialog(JSONObject it, JSONObject rp, View card, TextView ask) {
        AlertDialog.Builder d = dialog().setTitle(rp.optString("label") + " · " + it.optString("name")).setMessage(rp.optString("text"));
        String wa = rp.optString("wa");
        if (!wa.isEmpty()) {
            d.setPositiveButton("WhatsApp", (x, y) -> {
                open(wa, card, ask);
                waLog(it.optInt("id"), "respuesta " + rp.optString("label"));
            });
        }
        if (!it.optString("email").isEmpty()) {
            d.setNeutralButton("Correo", (x, y) -> {
                try {
                    JSONObject b = new JSONObject();
                    b.put("op", "reply");
                    b.put("id", it.optInt("id"));
                    b.put("reply", String.valueOf(rp.optInt("key")));
                    contact(b, card, ask, r -> {
                        toast("Respuesta enviada por correo.");
                        removeCard(card);
                    });
                } catch (Exception ignored) {
                    // JSONObject.put con claves fijas no falla.
                }
            });
        }
        d.setNegativeButton("Cancelar", null).show();
    }

    private static String money(double v) {
        NumberFormat f = NumberFormat.getIntegerInstance(new Locale("es", "CO"));
        return f.format(Math.round(v));
    }

    private void proposalDialog(JSONObject it, View card, TextView ask) {
        LinearLayout f = new LinearLayout(this);
        f.setOrientation(LinearLayout.VERTICAL);
        f.setPadding(dp(20), dp(8), dp(20), 0);
        f.addView(label("Paquete", MUTED, 13));
        Spinner sp = new Spinner(this);
        String[] names = new String[packages.length()];
        for (int i = 0; i < packages.length(); i++) {
            JSONObject pk = packages.optJSONObject(i);
            double pr = pk == null ? 0 : pk.optDouble("price", 0);
            names[i] = (pk == null ? "" : pk.optString("name")) + (pr > 0 ? " · $" + money(pr) : "");
        }
        ArrayAdapter<String> ad = new ArrayAdapter<>(this, android.R.layout.simple_spinner_item, names);
        ad.setDropDownViewResource(android.R.layout.simple_spinner_dropdown_item);
        sp.setAdapter(ad);
        f.addView(sp);
        f.addView(label("Precio", MUTED, 13));
        EditText price = new EditText(this);
        price.setInputType(InputType.TYPE_CLASS_NUMBER);
        price.setSingleLine(true);
        f.addView(price);
        f.addView(label("Nota para el cliente (opcional)", MUTED, 13));
        EditText note = new EditText(this);
        note.setHint("Ej.: incluye el dominio por un año");
        note.setMinLines(2);
        f.addView(note);
        sp.setOnItemSelectedListener(new android.widget.AdapterView.OnItemSelectedListener() {
            @Override
            public void onItemSelected(android.widget.AdapterView<?> parent, View view, int pos, long id) {
                JSONObject pk = packages.optJSONObject(pos);
                double pr = pk == null ? 0 : pk.optDouble("price", 0);
                price.setText(pr > 0 ? money(pr) : "");
            }

            @Override
            public void onNothingSelected(android.widget.AdapterView<?> parent) {
            }
        });
        dialog().setTitle("Propuesta para " + it.optString("name"))
                .setView(f)
                .setPositiveButton("Crear", (x, y) -> {
                    try {
                        JSONObject b = new JSONObject();
                        b.put("op", "proposal");
                        b.put("id", it.optInt("id"));
                        b.put("package", sp.getSelectedItemPosition());
                        b.put("price", price.getText().toString());
                        b.put("note", note.getText().toString());
                        contact(b, card, ask, r -> proposalReady(it, r, card, ask));
                    } catch (Exception ignored) {
                        // Claves fijas.
                    }
                })
                .setNegativeButton("Cancelar", null)
                .show();
    }

    private void proposalReady(JSONObject it, JSONObject r, View card, TextView ask) {
        String url = r.optString("url");
        String wa = r.optString("wa");
        String email = r.optString("email");
        GradientDrawable g = (GradientDrawable) card.getBackground();
        g.setStroke(dp(2), YELLOW);
        ask.setText("Propuesta lista: envíasela 👇");
        ask.setTextColor(YELLOW);
        AlertDialog.Builder d = dialog().setTitle("✓ Propuesta lista").setMessage("Envíasela a " + it.optString("name") + ". Te avisamos cuando la abra y si la acepta.\n\n" + url);
        if (!wa.isEmpty()) {
            d.setPositiveButton("WhatsApp", (x, y) -> {
                open(wa, card, ask);
                waLog(it.optInt("id"), "propuesta");
                main.postDelayed(() -> removeCard(card), 800);
            });
        }
        if (!email.isEmpty()) {
            d.setNeutralButton("Correo", (x, y) -> {
                try {
                    JSONObject b = new JSONObject();
                    b.put("op", "proposal_mail");
                    b.put("id", it.optInt("id"));
                    contact(b, card, ask, rr -> {
                        toast("Propuesta enviada por correo.");
                        removeCard(card);
                    });
                } catch (Exception ignored) {
                    // Claves fijas.
                }
            });
        }
        d.setNegativeButton("Copiar enlace", (x, y) -> {
            ClipboardManager cm = (ClipboardManager) getSystemService(CLIPBOARD_SERVICE);
            if (cm != null) {
                cm.setPrimaryClip(ClipData.newPlainText("Propuesta", url));
                toast("Enlace copiado.");
            }
        });
        d.show();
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

    private Button button(String text, int bg, int fg, int h) {
        Button b = new Button(this);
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
        b.setMinHeight(dp(h));
        b.setMinimumHeight(dp(h));
        b.setPadding(dp(8), dp(4), dp(8), dp(4));
        GradientDrawable g = new GradientDrawable();
        g.setColor(bg);
        g.setCornerRadius(dp(10));
        b.setBackground(g);
        LinearLayout.LayoutParams lp = new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT);
        lp.topMargin = dp(8);
        b.setLayoutParams(lp);
        return b;
    }

    private void toast(String s) {
        Toast.makeText(this, s, Toast.LENGTH_LONG).show();
    }
}
