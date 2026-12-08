package com.olzmedia.scraper;

import android.app.Activity;
import android.content.Intent;
import android.graphics.Color;
import android.graphics.Typeface;
import android.view.Gravity;
import android.view.View;
import android.view.ViewGroup;
import android.widget.LinearLayout;
import android.widget.TextView;

/** Barra de abajo para moverse entre las pantallas: Inicio, Contactar, Correos y Negocios. */
final class Nav {
    private Nav() {}

    static final int HOME = 0;
    static final int CONTACT = 1;
    static final int INBOX = 2;
    static final int MAIL = 3;
    static final int BUSINESS = 4;

    private static final String[][] TABS = {
            {"◉", "Inicio"},
            {"☎", "Contactar"},
            {"✉", "Respuestas"},
            {"➤", "Envíos"},
            {"☰", "Negocios"},
    };
    private static final Class<?>[] SCREENS = {MainActivity.class, TodayActivity.class, InboxActivity.class, MailActivity.class, ProspectsActivity.class};

    /** Pone el contenido arriba y la barra abajo. Devuelve la barra para poder actualizar el número de «Contactar». */
    static LinearLayout wrap(Activity a, View content, int current) {
        LinearLayout root = new LinearLayout(a);
        root.setOrientation(LinearLayout.VERTICAL);
        root.setBackgroundColor(Ui.BG);
        root.addView(content, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, 0, 1f));
        View line = new View(a);
        line.setBackgroundColor(Ui.LINE);
        root.addView(line, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, Ui.dp(a, 1)));
        LinearLayout bar = new LinearLayout(a);
        bar.setOrientation(LinearLayout.HORIZONTAL);
        bar.setBackgroundColor(Color.parseColor("#0E1016"));
        bar.setPadding(0, Ui.dp(a, 4), 0, Ui.dp(a, 6));
        for (int i = 0; i < TABS.length; i++) {
            final int tab = i;
            LinearLayout item = new LinearLayout(a);
            item.setOrientation(LinearLayout.VERTICAL);
            item.setGravity(Gravity.CENTER);
            item.setPadding(0, Ui.dp(a, 6), 0, Ui.dp(a, 4));
            boolean on = i == current;
            int color = on ? Ui.YELLOW : Ui.MUTED;
            TextView icon = new TextView(a);
            icon.setText(TABS[i][0]);
            icon.setTextSize(19);
            icon.setTextColor(color);
            icon.setGravity(Gravity.CENTER);
            item.addView(icon);
            TextView name = new TextView(a);
            name.setText(TABS[i][1]);
            name.setTextSize(10);
            name.setTextColor(color);
            name.setGravity(Gravity.CENTER);
            name.setTypeface(Typeface.DEFAULT, on ? Typeface.BOLD : Typeface.NORMAL);
            name.setTag("name" + i);
            name.setTag(R.id.nav_on, on);
            name.setSingleLine(true);
            item.addView(name);
            if (!on) {
                item.setOnClickListener(v -> go(a, tab));
            }
            bar.addView(item, new LinearLayout.LayoutParams(0, ViewGroup.LayoutParams.WRAP_CONTENT, 1f));
        }
        root.addView(bar, new LinearLayout.LayoutParams(ViewGroup.LayoutParams.MATCH_PARENT, ViewGroup.LayoutParams.WRAP_CONTENT));
        root.setTag(bar);
        update(root);
        fitSystemBars(root);
        return root;
    }

    /**
     * Android 15+ dibuja la app debajo de la barra de estado y de los botones del sistema
     * (atrás, inicio). Se deja ese espacio libre para que la barra de la app quede encima de ellos
     * y nada quede tapado; también cuando se abre el teclado.
     */
    static void fitSystemBars(View root) {
        if (android.os.Build.VERSION.SDK_INT < 35) {
            return; // Antes de Android 15 el sistema ya deja ese espacio.
        }
        root.setOnApplyWindowInsetsListener((v, in) -> {
            int top;
            int bottom;
            int left;
            int right;
            if (android.os.Build.VERSION.SDK_INT >= 30) {
                android.graphics.Insets bars = in.getInsets(android.view.WindowInsets.Type.systemBars() | android.view.WindowInsets.Type.displayCutout());
                android.graphics.Insets ime = in.getInsets(android.view.WindowInsets.Type.ime());
                top = bars.top;
                bottom = Math.max(bars.bottom, ime.bottom);
                left = bars.left;
                right = bars.right;
            } else {
                top = in.getSystemWindowInsetTop();
                bottom = in.getSystemWindowInsetBottom();
                left = in.getSystemWindowInsetLeft();
                right = in.getSystemWindowInsetRight();
            }
            v.setPadding(left, top, right, bottom);
            return in;
        });
        root.requestApplyInsets();
    }

    /** Muestra cuántos hay para contactar hoy en la pestaña. */
    static void update(View root) {
        if (root == null || !(root.getTag() instanceof LinearLayout)) {
            return;
        }
        LinearLayout bar = (LinearLayout) root.getTag();
        TextView name = bar.findViewWithTag("name" + CONTACT);
        if (name != null) {
            int n = Live.todayCount;
            name.setText(n > 0 ? "Contactar (" + n + ")" : "Contactar");
        }
        TextView inbox = bar.findViewWithTag("name" + INBOX);
        if (inbox != null) {
            int u = Live.unread;
            inbox.setText(u > 0 ? "Respuestas (" + u + ")" : "Respuestas");
            inbox.setTextColor(u > 0 && !Boolean.TRUE.equals(inbox.getTag(R.id.nav_on)) ? Ui.OK : (Boolean.TRUE.equals(inbox.getTag(R.id.nav_on)) ? Ui.YELLOW : Ui.MUTED));
        }
    }

    static void go(Activity a, int tab) {
        Intent i = new Intent(a, SCREENS[tab]);
        i.addFlags(tab == HOME ? Intent.FLAG_ACTIVITY_CLEAR_TOP | Intent.FLAG_ACTIVITY_SINGLE_TOP : Intent.FLAG_ACTIVITY_REORDER_TO_FRONT);
        a.startActivity(i);
        a.overridePendingTransition(0, 0);
    }
}
