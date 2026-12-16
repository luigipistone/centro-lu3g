"use strict";
const stats = JSON.parse(document.body.dataset.summary);
const fmt = (n) => n.toLocaleString("it-IT", { useGrouping: "always" });
const topMonth = Math.max(...stats.months),
    topDay = Math.max(...stats.days);
const month = stats.months.indexOf(topMonth),
    weekday = stats.days.indexOf(topDay);
const monthName = topMonth
    ? [
          "Gennaio",
          "Febbraio",
          "Marzo",
          "Aprile",
          "Maggio",
          "Giugno",
          "Luglio",
          "Agosto",
          "Settembre",
          "Ottobre",
          "Novembre",
          "Dicembre",
      ][month]
    : "Nessun dato";
const dayName = topDay
    ? [
          "Lunedì",
          "Martedì",
          "Mercoledì",
          "Giovedì",
          "Venerdì",
          "Sabato",
          "Domenica",
      ][weekday]
    : "Nessun dato";

const $ = (s) => document.getElementById(s),
    c = $("art"),
    g = c.getContext("2d"),
    pi = Math.PI,
    T = 2 * pi,
    s = Math.sin,
    k = Math.cos;
function text(
    str,
    x,
    y,
    size,
    color = fg,
    font = "A",
    tracking = -0.06,
    max = 942,
    align = "left",
) {
    g.font = size + "px " + font;
    g.letterSpacing = size * tracking + "px";
    g.fillStyle = color;
    g.textAlign = align;
    g.fillText(str, x, y, max);
    words.push(str);
}
function line(x, y, a, b, w, col) {
    g.strokeStyle = col;
    g.lineWidth = w;
    g.beginPath();
    g.moveTo(x, y);
    g.lineTo(a, b);
    g.stroke();
}
function disc(x, y, r, col) {
    g.fillStyle = col;
    g.beginPath();
    g.arc(x, y, r, 0, T);
    g.fill();
}
function star(x, y, r, n, col, a = 0) {
    g.fillStyle = col;
    g.beginPath();
    for (let j = 0; j < 2 * n; j++) {
        let v = a + (j * pi) / n,
            d = j % 2 ? r * 0.42 : r;
        g.lineTo(x + d * k(v), y + d * s(v));
    }
    g.closePath();
    g.fill();
}
const R = "#b00834",
    F = "#003d34",
    M = "#95f3c7",
    A = "#ffcd62",
    H = "#ffabc3",
    W = "#fff7e2",
    X = "#201025",
    N = "#13265b",
    red = "#ff304d";
let i = 0,
    paused = true,
    words = [],
    bg,
    fg,
    ac,
    t = 0,
    last = 0;
const clamp = (x) => Math.max(0, Math.min(x, 1)),
    ease = (x) => 1 - (1 - clamp(x)) ** 4,
    progress = (a, d = 0.72) => ease((t - a) / d);
function local(x, y, r, z, fn) {
    g.save();
    g.translate(x, y);
    g.rotate(r);
    g.scale(z, z);
    fn();
    g.restore();
}
const themes = [
    "#0c2145",
    "#751c32",
    "#0e3941",
    "#22214a",
    "#762138",
    "#0c3140",
].map((x) => [x, W, A]);
const gold = "#ecc075",
    iv = "#fff0ce",
    ink = "#101e32",
    pine = "#073535",
    wine = "#941f30",
    ice = "#c9e6de";
function rand(j) {
    let z = s(j * 137.24 + 2) * 1462;
    return z - Math.floor(z);
}
function rect(x, y, w, h, col, r = 0) {
    g.fillStyle = col;
    g.beginPath();
    g.roundRect(x, y, w, h, r);
    g.fill();
}
function poly(col, ...p) {
    g.fillStyle = col;
    g.beginPath();
    for (let j = 0; j < p.length; j += 2) g.lineTo(p[j], p[j + 1]);
    g.closePath();
    g.fill();
}
function ring(x, y, r, col, w = 2) {
    g.strokeStyle = col;
    g.lineWidth = w;
    g.beginPath();
    g.arc(x, y, r, 0, T);
    g.stroke();
}
function grad(y, a, b, h) {
    let v = g.createLinearGradient(0, y, 0, y + h);
    v.addColorStop(0, a);
    v.addColorStop(1, b);
    return v;
}
function tw(x, y, r, col = gold) {
    local(x, y, 0, r * (0.82 + 0.18 * k(t * 4 + x)), () => {
        poly(
            col,
            -0.16,
            -0.16,
            0,
            -1,
            0.16,
            -0.16,
            0.77,
            0,
            0.16,
            0.16,
            0,
            1,
            -0.16,
            0.16,
            -0.77,
            0,
        );
        disc(0, 0, 0.09, W);
    });
}
function type(
    str,
    x,
    y,
    size,
    font = "Bod",
    col = iv,
    delay = 0,
    max = 910,
    space = -0.065,
    align = "center",
) {
    const u = progress(delay, 0.85);
    g.save();
    g.globalAlpha = u;
    g.translate(0, (1 - u) * 65);
    text(str, x, y, size, col, font, space, max, align);
    g.restore();
}
function cap(str, y, col = gold, d = 0) {
    type(str, 540, y, 32, "D", col, d, 870, 0.175);
}
function peak(x, y, w, h, c1, c2, snow) {
    poly(c1, x - w, y + h, x, y, x + w, y + h);
    poly(
        c2,
        x,
        y,
        x + w,
        y + h,
        x + w * 0.16,
        y + h,
        x + w * 0.12,
        y + h * 0.51,
        x + w * 0.035,
        y + h * 0.39,
    );
    poly(
        snow,
        x - w * 0.6,
        y + h * 0.6,
        x,
        y,
        x + w * 0.26,
        y + h * 0.26,
        x + w * 0.08,
        y + h * 0.15,
        x + w * 0.22,
        y + h * 0.48,
        x - w * 0.055,
        y + h * 0.25,
        x - w * 0.15,
        y + h * 0.45,
        x - w * 0.13,
        y + h * 0.27,
    );
    for (let j = 1; j < 11; j++) {
        let v = 0.14 + 0.052 * j;
        poly(
            snow,
            x - w * v,
            y + h * v,
            x - w * (v + 0.036),
            y + h * (v + 0.036),
            x - w * (v + 0.065),
            y + h * (v + 0.17),
        );
    }
}
function fir(x, y, h, col, snow = false) {
    rect(x - h * 0.018, y - h * 0.33, h * 0.036, h * 0.33, col);
    for (let j = 0; j < 6; j++) {
        let z = y - h + j * 0.113 * h,
            w = (0.075 + j * 0.027) * h;
        poly(
            col,
            x,
            z,
            x + w,
            z + h * 0.32,
            x,
            z + h * 0.29,
            x - w,
            z + h * 0.32,
        );
        if (snow)
            poly(
                ice,
                x,
                z,
                x - w,
                z + h * 0.32,
                x - w * 0.15,
                z + h * 0.218,
                x,
                z + h * 0.24,
            );
    }
}
function village(x, y, z, house = wine) {
    local(x, y, 0, z, () => {
        rect(-92, -105, 184, 105, house);
        rect(23, -105, 69, 105, "#4e202a");
        rect(45, -161, 16, 55, ink);
        poly(house, -92, -105, -32, -178, 26, -105);
        poly(ink, -32, -178, 41, -178, 107, -99, 28, -99);
        line(-104, -98, -33, -181, 14, iv);
        line(-33, -181, 32, -98, 14, iv);
        line(-33, -181, 41, -181, 13, iv);
        for (let j = 0; j < 3; j++)
            for (let q = 0; q < 2; q++) {
                let a = -70 + j * 60,
                    b = -81 + q * 48;
                rect(a, b, 24, 30, j == 1 ? gold : "#ffe5a0");
                line(a + 12, b, a + 12, b + 30, 3, house);
                line(a, b + 14, a + 24, b + 14, 3, house);
            }
        disc(-32, -127, 10, gold);
        for (let j = 0; j < 6; j++) {
            let a = (t * 0.36 + j / 6) % 1;
            g.globalAlpha = 0.4 * (1 - a);
            disc(52 + a * 85 + 8 * k(a * 10), -172 - a * 115, 9 + a * 23, iv);
        }
        g.globalAlpha = 1;
    });
}
function hills(idx) {
    const shift = 15 * s(t * 0.52),
        night = idx == 0 || idx == 3 || idx == 5;
    let lo = night ? "#547494" : "#76748b",
        mid = night ? "#294968" : "#504158";
    peak(190 + shift, 884, 590, 612, lo, mid, ice);
    peak(790 + shift, 748, 686, 752, lo, mid, iv);
    peak(471 + shift, 992, 465, 510, "#39717a", "#174759", ice);
    for (let j = 0; j < 2; j++) {
        let y = 1360 + j * 180;
        g.fillStyle = j ? "#97c3c4" : ice;
        g.beginPath();
        g.moveTo(-50, y);
        g.quadraticCurveTo(550, y - 320 + j * 490, 1150, y - 76 - j * 190);
        g.lineTo(1150, 1980);
        g.lineTo(-50, 1980);
        g.fill();
    }
    for (let j = 0; j < 58; j++) {
        let x = j * 20 - 30 + shift,
            y = 1360 - 177 * s((pi * x) / 1100);
        fir(x, y, 45 + rand(j) * 119, "#1c515b");
    }
    for (let j = 0; j < 7; j++)
        village(
            85 + j * 159 + shift * 1.6,
            1380 - 65 * s(j * 0.88),
            0.43 + rand(j) * 0.42,
            j % 2 ? wine : ink,
        );
    for (let j = 0; j < 52; j++) {
        let x = j * 24 - 72 + shift * 2,
            y = 1550 + 55 * s(x * 0.006);
        fir(x, y, 103 + rand(j + 50) * 210, "#0e3c44");
    }
    poly(ink, 0, 1390, 570, 1580, 1080, 1350, 1080, 1920, 0, 1920);
    for (let j = 0; j < 20; j++) {
        let x = j * 62 - 75 + shift * 3;
        fir(
            x,
            1600,
            (1.2 + rand(j)) * (118 + (295 * Math.abs(x - 530)) / 540),
            ink,
        );
    }
}
function cable(x, y, z) {
    local(x, y, 0.035 * s(t * 3), z, () => {
        line(-42, 14, 47, -16, 15, ink);
        line(0, 0, 0, 94, 12, ink);
        line(-57, 94, 57, 94, 12, ink);
        rect(-129, 96, 258, 198, red, 44);
        rect(-121, 111, 242, 99, ink, 25);
        for (let j = 0; j < 3; j++) {
            let a = -109 + j * 75;
            rect(a, 120, 67, 81, grad(120, "#98d7de", "#244161", 84), 10);
            poly("#ffffff75", a, 120, a + 19, 120, a, 169);
        }
        line(-124, 223, 124, 223, 6, iv);
        rect(-116, 91, 232, 13, iv, 6);
        text("CENTRO   •   26", 0, 269, 23, iv, "D", 0.11, 210, "center");
    });
}
function ribbon(x, y, z) {
    local(x, y, 0.14, z, () => {
        for (let d of [-1, 1]) {
            g.save();
            g.scale(d, 1);
            poly(wine, 0, 0, 44, 0, 116, 188, 61, 163, 31, 210);
            poly(red, 0, 0, 31, 12, 61, 163, 31, 210);
            g.fillStyle = red;
            g.beginPath();
            g.moveTo(0, 0);
            g.bezierCurveTo(215, -199, 247, 118, 0, 20);
            g.fill();
            g.fillStyle = "#77152c";
            g.beginPath();
            g.moveTo(12, 9);
            g.bezierCurveTo(172, -59, 226, 82, 12, 9);
            g.fill();
            g.restore();
        }
        rect(-34, -29, 68, 76, grad(-29, "#ff7460", wine, 75), 18);
    });
}
function ornament(x, y, r, phase) {
    local(x, 0, 0.055 * s(t * 2 + phase), 1, () => {
        line(0, 0, 0, y - r, 3, gold);
        rect(-r * 0.15, y - r * 1.12, r * 0.3, r * 0.2, gold, 9);
        let a = g.createRadialGradient(-r * 0.34, y - r * 0.46, 1, 0, y, r);
        a.addColorStop(0, "#ffb08d");
        a.addColorStop(0.38, "#f53430");
        a.addColorStop(0.89, "#8e0b2f");
        a.addColorStop(1, "#e34034");
        disc(0, y, r, a);
        ring(0, y, r * 0.92, gold, 3);
        ring(0, y, r * 0.89, gold, 1);
        for (let j = 0; j < 36; j++) {
            let b = (T * j) / 36 + t * 0.09;
            star(
                r * 0.816 * k(b),
                y + r * 0.816 * s(b),
                j % 3 ? 5 : 12,
                4,
                gold,
                b,
            );
        }
    });
}
function burst(x, y, r, p, col) {
    let u = (t * 0.48 + p) % 1;
    g.save();
    g.globalAlpha = s(pi * u);
    for (let j = 0; j < 36; j++) {
        let a = (T * j) / 36,
            d = r * ease(u) * (1 - 0.26 * (j % 2)),
            q = 0.4 + u * 0.58;
        line(
            x + d * k(a) * q,
            y + d * s(a) * q,
            x + d * k(a),
            y + d * s(a),
            3,
            col,
        );
        disc(x + d * k(a), y + d * s(a), 5, iv);
    }
    g.restore();
}
const grain = document.createElement("canvas");
grain.width = grain.height = 256;
let ctx = grain.getContext("2d"),
    im = ctx.createImageData(256, 256);
for (let j = 0; j < im.data.length; j += 4) {
    let l = Math.random() * 255;
    im.data.set([l, l, l, 26], j);
}
ctx.putImageData(im, 0, 0);
const pat = g.createPattern(grain, "repeat");
const palette = [0, 1, 2, 3, 4, 1, 2, 0, 5];
function render(index, time) {
    t = time;
    words = [];
    [bg, fg, ac] = themes[palette[index]];
    g.lineCap = "round";
    g.lineJoin = "round";
    rect(
        0,
        0,
        1080,
        1920,
        grad(
            0,
            bg,
            ["#ef926c", "#de543c", "#197364", "#b95862", "#ed9558", "#0c6561"][
                palette[index]
            ],
            1350,
        ),
    );
    for (let j = 0; j < 70; j++) {
        let x = rand(j) * 1080,
            y = rand(j + 700) * 1210;
        if (j % 10 == 0) tw(x, y, 18);
        else disc(x, y, rand(j + 88) * 3, "#fff9e591");
    }
    if (index > 0 && index < 8)
        rect(0, 1240, 1080, 680, grad(1240, "#1c0c2000", "#1c0c20aa", 680));
    if (index == 0) {
        disc(633, 965, 297, grad(680, iv, "#ffbb59", 560));
        ring(633, 965, 312, gold);
        ring(633, 965, 326, gold, 1);
        hills(index);
        cap("LA TUA STAGIONE • 2026", 246);
        type("Un anno", 540, 436, 194, "Bod", iv, 0.08);
        type("al Centro", 525, 616, 218, "S", iv, 0.25);
        for (let j = 0; j < 2; j++)
            line(0, 954 + j * 14, 1080, 576 + j * 14, 5, ink);
        let x = 190 + 119 * t;
        cable(x, 954 - x * 0.35, 1.08);
        tw(140, 650, 56);
        tw(937, 384, 39);
        type("2026", 529, 1730, 306, "Bod", gold, 0.55);
    } else if (index === 1) {
        for (let q of [-1, 1])
            for (let j = 0; j < 5; j++)
                fir(
                    540 + q * (400 + j * 47),
                    1930,
                    490 + j * 174,
                    j % 2 ? ink : pine,
                    true,
                );
        cap("01   /   I TRAGUARDI", 247);
        type("Sotto l’albero", 540, 433, 158, "S", iv, 0.12);
        let y = 990 - 90 * (1 - progress(0.28, 1.18));
        local(540 + 24 * s(t * 2), y, 0, progress(0.25, 0.95), () => {
            local(0, -510, 0, 1, () => ornament(0, 510, 411, 0));
            ribbon(0, -399, 0.83);

            text(
                "" + Math.round(stats.personal * progress(0.58, 1.95)),
                0,
                69,
                274,
                iv,
                "Bod",
                -0.07,
                620,
                "center",
            );
            text(stats.personal === 1 ? "TASK COMPLETATO" : "TASK COMPLETATI", 0, 173, 35, iv, "D", 0.11, 550, "center");
            tw(0, -214, 47);
        });
        type(
            stats.personal ? "Ogni spunta" : "Nessuna chiusura",
            540,
            1570,
            104,
            "Bod",
            iv,
            1.2,
        );
        type(
            stats.personal ? "è un regalo." : "registrata.",
            540,
            1694,
            139,
            "S",
            iv,
            1.46,
        );
    } else if (index === 2) {
        cap("02   /   I PROGETTI", 245);
        type("La tua firma", 540, 431, 157, "S", iv, 0.12);
        disc(540, 976, 380, ink);
        ring(540, 976, 337, gold);
        ring(540, 976, 324, gold, 1);
        local(540, 976, 0.05 * t, 1, () => {
            for (let j = 0; j < 96; j++) {
                let a = (j * T) / 96;
                local(
                    386 * k(a),
                    386 * s(a),
                    a + 0.65,
                    progress(0.18 + j * 0.009),
                    () => {
                        for (let n = -4; n <= 4; n++)
                            line(
                                -40,
                                0,
                                90 + 9 * k(n),
                                n * 11,
                                5,
                                ["#4fa885", "#0a5340", "#8fc594"][j % 3],
                            );
                        if (j % 4 == 0) {
                            disc(0, 0, 23, wine);
                            disc(-6, -6, 16, red);
                            disc(-10, -11, 5, iv);
                        }
                        if (j % 8 == 2) tw(0, 0, 25);
                    },
                );
            }
        });
        type(
            "" + Math.round(stats.projects * progress(0.45, 1.67)),
            540,
            1045,
            321,
            "Bod",
            gold,
            0.3,
            509,
        );
        cap(stats.projects === 1 ? "PROGETTO" : "PROGETTI", 1141, iv, 0.7);
        tw(540, 781, 48);
        ribbon(540, 1370, 0.82);
        type(
            stats.projects ? "In ognuno hai portato" : "Nessuna chiusura",
            540,
            1631,
            64,
            "D",
            iv,
            1,
            0.05 * 16000,
            -0.035,
        );
        type(
            stats.projects
                ? "a termine almeno un task."
                : "su progetto registrata.",
            540,
            1710,
            64,
            "D",
            iv,
            1.1,
            880,
            -0.035,
        );
    } else if (index === 3) {
        cap("03   /   LA VETTA", 241);
        type(monthName, 540, 455, 209, "Bod", iv, 0.12);
        burst(883, 678, 185, 0.3, gold);
        burst(178, 746, 173, 0.76, iv);
        type(fmt(topMonth), 540, 804, 333, "Bod", gold, 0.39);
        cap(topMonth === 1 ? "TASK COMPLETATO" : "TASK COMPLETATI", 899, iv, 0.54);
        const vals = stats.months;
        for (let j = 0; j < 12; j++) {
            let x = 117 + j * 77,
                y =
                    1411 -
                    ((vals[j] * 425) / Math.max(1, topMonth)) *
                        progress(0.34 + 0.093 * j, 1.2);
            rect(
                x - 34,
                y,
                68,
                1412 - y,
                topMonth && vals[j] === topMonth ? red : ink,
            );
            poly(iv, x - 38, y + 3, x, y - 40, x + 38, y + 3);
            for (let b = y + 14; b < 1396; b += 31)
                for (let l = -1; l <= 1; l++)
                    rect(
                        x + l * 18 - 5,
                        b,
                        10,
                        17,
                        rand(Math.round(b - y) + j + l) > 0.31
                            ? gold
                            : "#ffffff39",
                    );
            text("GFMAMGLASOND"[j], x, 1471, 35, iv, "D", 0, 60, "center");
            if (topMonth && vals[j] === topMonth) tw(x, y - 76, 42);
        }
        type(
            topMonth ? "Il mese più" : "Nessuna chiusura",
            540,
            1608,
            105,
            "Bod",
            iv,
            1.3,
        );
        type(
            topMonth ? "intenso." : "registrata.",
            540,
            1735,
            147,
            "S",
            gold,
            1.52,
        );
    } else if (index === 4) {
        cap("04   /   IL RITMO", 247);
        type(dayName, 540, 459, 218, "S", iv, 0.12);
        local(540, 989, 0, progress(0.23), () => {
            for (let j = 0; j < 3; j++) ring(0, 0, 438 - j * 10, gold, 3);
            disc(0, 0, 410, iv);
            disc(0, 0, 389, ink);
            for (let j = 0; j < 60; j++) {
                let a = (T * j) / 60;
                line(
                    k(a) * 377,
                    s(a) * 377,
                    k(a) * (j % 5 ? 358 : 323),
                    s(a) * (j % 5 ? 358 : 323),
                    j % 5 ? 3 : 9,
                    gold,
                );
            }
            local(0, 0, t * 0.28, 1, () => {
                for (let j = 0; j < 8; j++) {
                    g.rotate(pi / 4);
                    poly("#27445a", 0, 0, -36, -226, 0, -312, 36, -226);
                    poly("#3e586c", 0, 0, 0, -312, 36, -226);
                }
            });
            disc(0, 0, 233, ink);
            ring(0, 0, 233, gold);
            tw(0, -159, 37);
            text(
                "" + Math.round(topDay * progress(0.54, 1.8)),
                0,
                45,
                192,
                iv,
                "Bod",
                -0.065,
                389,
                "center",
            );
            text(topDay === 1 ? "TASK CHIUSO" : "TASK CHIUSI", 0, 132, 34, gold, "D", 0.105, 340, "center");
            disc(348 * k(t * 1.3), 348 * s(t * 1.3), 16, red);
        });
        type(
            topDay ? "Il tuo giorno" : "Nessuna chiusura",
            540,
            1600,
            112,
            "Bod",
            iv,
            1.15,
        );
        type(
            topDay ? "con più task chiusi." : "registrata.",
            540,
            1734,
            131,
            "S",
            iv,
            1.36,
        );
    } else if (index === 5) {
        cap("05   /   TEAM LU3G", 247);
        type("A tutto vapore", 530, 440, 148, "S", iv, 0.12);
        type(
            Math.round(stats.team * progress(0.32, 1.94)).toLocaleString(
                "it-IT",
                { useGrouping: "always" },
            ),
            540,
            752,
            317,
            "Bod",
            gold,
            0.24,
            820,
        );
        cap(stats.team === 1 ? "TASK COMPLETATO" : "TASK COMPLETATI", 850, iv, 0.55);
        tw(117, 640, 45);
        tw(963, 555, 39);
        disc(789, 1110, 174, "#ffda8b");
        for (let j = 0; j < 5; j++)
            peak(
                j * 282 - 46,
                1000 + 99 * s(j * 3.9),
                350,
                510,
                "#774459",
                "#492e4d",
                "#ffeacc",
            );
        for (let j = 0; j < 46; j++)
            fir(j * 26 - 30, 1430, 180 + rand(j) * 132, "#392538");
        rect(0, 1280, 1080, 640, ink);
        for (let j = 0; j < 5; j++) {
            let x = 108 + j * 216;
            rect(
                x - 83,
                1336,
                166,
                600,
                grad(1336, "#ed906d", "#76415b", 440),
                [83, 83, 0, 0],
            );
            for (let l = 0; l < 7; l++)
                fir(
                    x - 60 + l * 20,
                    1950,
                    300 + rand(j * 7 + l) * 150,
                    "#392538",
                );
            for (let l = 0; l < 11; l++) {
                let a = pi + (l * pi) / 10;
                line(
                    x + k(a) * 90,
                    1419 + s(a) * 90,
                    x + k(a) * 105,
                    1419 + s(a) * 105,
                    3,
                    "#90525b",
                );
            }
        }
        line(0, 1290, 1080, 1290, 11, iv);
        line(0, 1312, 1080, 1312, 4, gold);
        local(220 + t * 142, 1280, 0, 1, () => {
            for (let j = 1; j <= 6; j++) {
                let x = -225 * j - 124;
                rect(x, -109, 210, 90, wine, 8);
                rect(x - 6, -118, 222, 14, iv, 6);
                rect(x, -47, 210, 6, gold);
                for (let l = 0; l < 6; l++)
                    rect(x + 9 + l * 33, -94, 24, 37, l % 2 ? gold : iv, 4);
                for (let q of [30, 180]) disc(x + q, -15, 14, ink);
            }
            rect(-142, -162, 110, 136, red, 8);
            rect(-152, -172, 130, 16, iv, 7);
            rect(-123, -143, 62, 54, gold, 6);
            rect(-41, -102, 146, 84, ink, 18);
            rect(53, -151, 30, 60, ink);
            rect(43, -163, 50, 21, ink, 4);
            rect(-143, -51, 267, 19, red);
            for (let l = 0; l < 4; l++) {
                let x = -108 + l * 60;
                disc(x, -25, 26, ink);
                ring(x, -25, 21, gold, 4);
                line(x, -25, x + 16 * k(7 * t), -25 + 16 * s(7 * t), 5, iv);
            }
            disc(108, -80, 10, iv);
            poly("#fff1aa55", 112, -80, 410, -150, 410, 0);
            for (let j = 0; j < 23; j++) {
                let v = (j / 23 + t * 0.45) % 1;
                g.globalAlpha = (1 - v) * 0.83;
                disc(
                    70 - v * 355,
                    -174 - 148 * v + 9 * s(v * 13 + t),
                    12 + v * 45,
                    iv,
                );
            }
            g.globalAlpha = 1;
        });
        for (let j = 0; j < 19; j++)
            fir(j * 68 - 65, 1990, 275 + rand(j) * 193, ink);
    } else if (index === 6) {
        cap("06   /   TEAM LU3G", 245);
        type("Nuove vette", 530, 429, 158, "S", iv, 0.1);
        local(
            540,
            976 + 210 * (1 - progress(0.13)),
            0.045 * s(t * 1.25) - 0.05,
            progress(0.12),
            () => {
                rect(-369, -456, 738, 924, iv);
                for (let j = -12; j <= 12; j++)
                    for (let d of [-1, 1]) disc(d * 367, j * 36, 13, iv);
                for (let j = -10; j <= 10; j++)
                    for (let d of [-1, 1]) disc(j * 36, d * 456, 13, iv);
                g.save();
                g.beginPath();
                g.rect(-340, -428, 680, 866);
                g.clip();
                rect(
                    -340,
                    -428,
                    680,
                    866,
                    grad(-428, "#162e51", "#fa9b69", 808),
                );
                for (let j = 0; j < 34; j++) {
                    let a = (T * j) / 34 + 0.08 * t;
                    line(
                        102,
                        218,
                        102 + 860 * k(a),
                        218 + 860 * s(a),
                        3,
                        "#ffca7633",
                    );
                }
                disc(102, 218, 221, gold);
                text(
                    Math.round(stats.teamProjects * progress(0.38, 1.64)) + "",
                    0,
                    -148,
                    301,
                    iv,
                    "Bod",
                    -0.06,
                    550,
                    "center",
                );
                text(stats.teamProjects === 1 ? "PROGETTO" : "PROGETTI", 0, -71, 45, gold, "D", 0.16, 520, "center");
                peak(-248, 131, 344, 397, "#577790", "#32546d", ice);
                peak(247, 173, 336, 390, "#527590", "#28485c", iv);
                peak(17, 107, 368, 395, "#196164", "#0b3847", iv);
                line(17, 111, 17, -20, 7, ink);
                disc(17, -22, 7, gold);
                poly(
                    red,
                    20,
                    -21,
                    92,
                    -14,
                    171,
                    -18 + 10 * s(4 * t),
                    145,
                    12,
                    171,
                    39 + 10 * s(4 * t),
                    82,
                    45,
                    20,
                    36,
                );
                for (let j = 0; j < 25; j++)
                    fir(-356 + j * 31, 474, 80 + rand(j) * 144, ink);
                g.restore();
                tw(-275, -318, 31);
                tw(274, -213, 42);
            },
        );
        local(842, 1321 + 140 * (1 - progress(1)), 0.25, progress(1), () => {
            disc(0, 0, 133, wine);
            ring(0, 0, 120, gold, 3);
            ring(0, 0, 105, gold);
            text("LU3G", 0, 4, 58, iv, "Bod", -0.04, 190, "center");
            text("2026", 0, 57, 38, iv, "D", 0.11, 150, "center");
            tw(0, -66, 21);
        });
        type(
            stats.teamProjects ? "Con almeno un task" : "Nessuna chiusura",
            540,
            1603,
            65,
            "D",
            iv,
            0.84,
        );
        type(
            stats.teamProjects
                ? "completato dal team."
                : "su progetto registrata.",
            540,
            1686,
            65,
            "D",
            iv,
            1,
        );
    } else if (index === 7) {
        cap("07   /   TEAM LU3G", 248);
        type("In cordata", 535, 429, 166, "S", iv, 0.1);
        type(
            "" + Math.round(stats.shared * progress(0.28, 1.65)),
            540,
            733,
            314,
            "Bod",
            gold,
            0.24,
        );
        cap("SU " + fmt(stats.teamProjects) + (stats.teamProjects === 1 ? " PROGETTO" : " PROGETTI"), 830, iv, 0.55);
        disc(182, 1111, 174, iv);
        tw(854, 692, 59);
        tw(272, 550, 34);
        peak(120, 1056, 448, 496, "#7595ac", "#536783", iv);
        peak(588, 976, 440, 483, "#446783", "#224260", ice);
        poly(grad(1060, "#42637b", ink, 860), 0, 1460, 1080, 1028, 1080, 1920, 0, 1920);
        poly("#ffffff14", 1080, 1059, 670, 1450, 800, 1390, 390, 1920, 1080, 1920);
        poly("#05153155", 1080, 1340, 870, 1700, 934, 1620, 720, 1920, 1080, 1920);
        poly(ice, 0, 1445, 1080, 1013, 1080, 1059, 0, 1491);
        for (let j = 0; j < 4; j++) {
            let x = 61 + j * 224 + 47 * t,
                y = 1450 - x * 0.4,
                phase = 5 * t + j * 1.3;
            local(x, y, 0, 1, () => {
                if (j < 3) {
                    g.beginPath();
                    g.moveTo(0, -88);
                    g.quadraticCurveTo(120, -65, 224, -178);
                    g.lineWidth = 7;
                    g.strokeStyle = gold;
                    g.stroke();
                }
                for (let d of [-1, 1]) {
                    let dx = d * 30 * s(phase),
                        dy = -dx * 0.4 - 17 * Math.max(0, d * k(phase));
                    line(0, -85, dx * 0.5 + 14, -45 + dy * 0.6, 18, ink);
                    line(dx * 0.5 + 14, -45 + dy * 0.6, dx, dy - 4, 15, ink);
                    line(dx - 5, dy, dx + 16, dy - 7, 12, ink);
                }
                rect(-46, -149, 39, 66, ink, 12);
                line(-3, -93, 15, -149, 52, j % 2 ? red : gold);
                line(14, -140, 34, -108, 15, ink);
                line(34, -108, 66, -136, 14, ink);
                line(67, -152, 81, -34, 6, ink);
                disc(22, -183, 22, ink);
                rect(-1, -203, 49, 21, j % 2 ? gold : red, 10);
                disc(21, -208, 8, iv);
            });
        }
        type(
            stats.shared
                ? "Almeno due persone hanno completato"
                : "Nessun progetto con task chiusi",
            540,
            1602,
            53,
            "D",
            iv,
            1,
            920,
            -0.025,
        );
        type(
            stats.shared ? "task nello stesso progetto." : "da più persone.",
            540,
            1683,
            53,
            "D",
            iv,
            1.16,
            920,
            -0.025,
        );
    } else {
        hills(5);
        burst(177, 584, 190, 0.4, gold);
        burst(889, 565, 178, 0.1, iv);
        type("Buone feste", 533, 361, 165, "S", iv, 0.1);
        cap("IL NOSTRO 2026 AL CENTRO", 475, gold, 0.3);
        local(
            540,
            1100 + 900 * (1 - progress(0.33, 1.1)),
            0.03 * s(t * 1.5),
            1,
            () => {
                rect(-445, -424, 890, 853, iv, 31);
                g.strokeStyle = wine;
                g.lineWidth = 3;
                g.strokeRect(-417, -395, 834, 795);
                text(
                    "LU3G    /    STAGIONE 2026",
                    0,
                    -290,
                    38,
                    wine,
                    "D",
                    0.1,
                    740,
                    "center",
                );
                for (let row = 0; row < 2; row++) {
                    let y = -186 + row * 302;
                    line(-371, y - 57, 371, y - 57, 2, wine);
                    text(
                        row ? "TUTTO IL TEAM" : "IL TUO ANNO",
                        0,
                        y,
                        32,
                        wine,
                        "D",
                        0.13,
                        700,
                        "center",
                    );
                    line(0, y + 35, 0, y + 208, 2, wine);
                    for (let j = 0; j < 2; j++) {
                        let x = j ? 196 : -196;
                        text(
                            (row
                                ? [fmt(stats.team), fmt(stats.teamProjects)]
                                : [fmt(stats.personal), fmt(stats.projects)])[
                                j
                            ],
                            x,
                            y + 151,
                            134,
                            ink,
                            "Bod",
                            -0.06,
                            338,
                            "center",
                        );
                        text(
                            j ? ((row ? stats.teamProjects : stats.projects) === 1 ? "PROGETTO" : "PROGETTI")
                              : ((row ? stats.team : stats.personal) === 1 ? "TASK CHIUSO" : "TASK CHIUSI"),
                            x,
                            y + 206,
                            32,
                            wine,
                            "D",
                            0.075,
                            336,
                            "center",
                        );
                    }
                }
            },
        );
        ribbon(
            540,
            592 + 900 * (1 - progress(0.33, 1.1)),
            progress(0.58) * 0.69,
        );
        type("Grazie, team!", 540, 1721, 112, "S", gold, 1.38);
    }
    // Continue the scene below the caption, keeping the centre clear.
    if (index !== 5 && index !== 7) {
        const forest = [0, 6, 8].includes(index);
        const shade = forest ? "#124551" : "#25092266";
        const shift = 12 * s(t * 0.6);
        for (let j = 0; j < 34; j++) {
            const x = j * 36 - 54 + shift;
            const y = 1980 - 92 * s(j * 0.23 + index);
            fir(x, y, 108 + rand(j + index) * 87, shade);
        }
        for (let j = 0; j < 19; j++) {
            const x = j * 68 - 75 + shift * 2;
            fir(x, 2010, 147 + rand(j) * 85 + 116 * Math.pow((x - 540) / 540, 4),
                forest ? "#081929" : "#190f29a6");
        }
    }
    for (let j = 0; j < 112; j++) {
        let x = rand(j + 32) * 1090 + 19 * s(t + j),
            y = (rand(j + 56) * 1920 + t * (35 + rand(j) * 95)) % 1920;
        if (index === 8 && x > 76 && x < 1004 && y > 636 && y < 1587) continue;
        disc(x, y, 1 + rand(j + 47) * 4, "#fff9ebae");
    }
    for (let j = 0; j < 3; j++) {
        let y = 85 + j * 16;
        line(84, y, 103, y, 10, iv);
        line(135, y, 154, y, 10, iv);
        disc(119, y, 6, iv);
    }
    text("Il Centro", 174, 117, 43, iv, "D", -0.04);
    text("WRAPPED   •   2026", 993, 116, 33, iv, "D", 0.11, 500, "right");
    tw(540, 102, 31);
    g.fillStyle = pat;
    g.fillRect(0, 0, 1080, 1920);
    if (t > 5.52 && index < 8) {
        let v = (t - 5.52) / 0.48;
        local(540, 960, v * 0.4, 1, () => {
            star(0, 0, 3300 * v * v, 9, gold);
            star(0, 0, 3020 * v * v, 9, themes[palette[index + 1]][0]);
        });
    }
}
let elapsed = 0,
    ready = false;
let press = null;
function bars() {
    Array.from($("nav").children).forEach((el, j) => {
        el.style.setProperty(
            "--fill",
            (j < i ? 100 : j > i ? 0 : (100 * elapsed) / 6) + "%",
        );
        el.setAttribute("aria-current", j === i ? "step" : "false");
    });
}
function go(n) {
    if (!ready) return;
    i = Math.max(0, Math.min(8, n));
    elapsed = paused ? 3.15 : 0;
    last = performance.now();
    c.setAttribute(
        "aria-label",
        [
            "Il tuo anno al Centro",
            stats.personal + " task completati",
            stats.projects + " progetti",
            monthName + ", " + topMonth + " task",
            dayName + ", " + topDay + " task",
            "Team LU3G, " + stats.team + " task",
            stats.teamProjects + " progetti",
            stats.shared + " progetti condivisi",
            "Tu e il team LU3G, " +
                stats.personal +
                " task personali e " +
                stats.team +
                " complessivi",
        ][i],
    );
    $("count").textContent = i + 1 + " / 9";
    $("msg").textContent = "";
    document.body.style.setProperty("--halo", themes[palette[i]][0] + "50");
    render(i, elapsed);
    bars();
    schedule();
}
function step(d) {
    if (i === 8 && d > 0) {
        paused = false;
        go(0);
        pause(false);
        return;
    }
    if (elapsed >= 6) pause(false);
    go(i + d);
}
function tick(now) {
    if (!paused && ready && !press) {
        elapsed += Math.max(0, Math.min(0.2, (now - last) / 1000));
        if (elapsed >= 6) {
            if (i === 8) {
                elapsed = 6;
                pause(true);
                $("msg").textContent =
                    "Fine · Premi ▶ per rivedere il tuo anno";
            } else go(i + 1);
        }
        render(i, elapsed);
        bars();
    }
    last = now;
    requestAnimationFrame(tick);
}
let audible = false;
const song = new Audio(document.body.dataset.music);
function schedule() {
    if (!audible || paused) {
        song.pause();
        return;
    }
    song.currentTime = i * 6 + elapsed;
    song.play().catch(() => {
        $("msg").textContent = "Audio non disponibile in questo browser";
    });
}
$("sound").onclick = () => {
    audible = !audible;
    $("sound").textContent = audible ? "♪ On" : "♪ Off";
    schedule();
};
function pause(v) {
    paused = v;
    $("play").ariaLabel = v ? "Riproduci" : "Pausa";
    $("play").innerHTML =
        '<svg viewBox="0 0 24 24">' +
        (v ? '<path d="M6 4v16l13-8Z"/>' : '<path d="M8 5v14m8-14v14"/>') +
        "</svg>";
    schedule();
}
$("play").onclick = () => {
    if (elapsed >= 6) {
        paused = false;
        go(0);
        pause(false);
    } else pause(!paused);
};
$("prev").onclick = () => step(-1);
$("next").onclick = () => step(1);
for (let n = 0; n < 9; n++) {
    const el = document.createElement("button");
    el.ariaLabel = "Storia " + (n + 1);
    el.onclick = () => {
        if (elapsed >= 6) pause(false);
        go(n);
    };
    $("nav").append(el);
}
c.oncontextmenu = (e) => e.preventDefault();
c.onpointerdown = (e) => {
    if (!e.isPrimary || e.button !== 0 || press) return;
    press = {
        id: e.pointerId,
        x: e.clientX,
        y: e.clientY,
        time: performance.now(),
    };
    c.setPointerCapture(e.pointerId);
    song.pause();
    press.timer = setTimeout(() => {
        $("msg").textContent = paused
            ? "In pausa"
            : "In pausa · Rilascia per riprendere";
    }, 235);
};
function release(e) {
    if (!press || e.pointerId !== press.id) return;
    const q = press;
    press = null;
    clearTimeout(q.timer);
    last = performance.now();
    const dx = e.clientX - q.x,
        dy = e.clientY - q.y;
    $("msg").textContent =
        elapsed >= 6 ? "Fine · Premi ▶ per rivedere il tuo anno" : "";
    if (e.type === "pointerup") {
        if (Math.abs(dx) > 32 && Math.abs(dx) > Math.abs(dy))
            return step(dx < 0 ? 1 : -1);
        if (last - q.time < 235 && Math.hypot(dx, dy) < 20)
            return step(
                q.x < c.getBoundingClientRect().left + c.clientWidth / 2
                    ? -1
                    : 1,
            );
    }
    schedule();
}
c.onpointerup = c.onpointercancel = c.onlostpointercapture = release;
document.onkeydown = (e) => {
    if (e.key === "Escape")
        parent.postMessage("wrapped:close", location.origin);
    if (e.key === "ArrowLeft") step(-1);
    if (e.key === "ArrowRight") step(1);
    if (e.code === "Space") {
        e.preventDefault();
        if (!e.repeat) $("play").click();
    }
};
document.onvisibilitychange = () => {
    if (document.hidden) {
        clearTimeout(press?.timer);
        press = null;
        pause(true);
    }
};
async function output(share) {
    pause(true);
    let n = i;
    elapsed = 3.3;
    render(i, elapsed);
    bars();
    const blob = await new Promise((r) => c.toBlob(r)),
        file = new File([blob], "Centro-Wrapped-2026-0" + (n + 1) + ".png", {
            type: "image/png",
        });
    if (share && navigator.canShare?.({ files: [file] })) {
        try {
            await navigator.share({ files: [file] });
            return;
        } catch (e) {
            if (e.name == "AbortError") return;
        }
    }
    let a = document.createElement("a");
    a.href = URL.createObjectURL(blob);
    a.download = file.name;
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 30000);
    $("msg").textContent = share
        ? "Condivisione diretta non disponibile. PNG pronto da allegare."
        : "PNG · 1080 × 1920 · Solo questa storia";
}
$("share").onclick = () => output(true);
$("save").onclick = () => output(false);
function start() {
    if (ready) return;
    ready = true;
    pause(matchMedia("(prefers-reduced-motion: reduce)").matches);
    go(0);
    requestAnimationFrame(tick);
}
Promise.allSettled(
    ["A", "Bod", "S", "D"].map((f) => document.fonts.load("40px " + f)),
).then(() => {
    if (parent === window) return start();
    window.addEventListener("message", (e) => {
        if (
            e.origin === location.origin &&
            e.source === parent &&
            e.data === "wrapped:start"
        )
            start();
    });
    parent.postMessage("wrapped:ready", location.origin);
});
