// 立ち絵を、背景から切り抜いて大きく見せる（キャラ詳細・一覧・編成・ホーム・ガチャ・ランキング・対戦）
//
// 立ち絵の画像には、背景が白いもの（JPEG から変換した PNG など）と、透明なものがある。
//   1. 画像の四隅が白なら、端から続いている白い部分を透明にする（塗りつぶしと同じ考え方）。
//      キャラの中の白（目・服など）は、端から続いていないので残る
//   2. 透明な余白を切り落として、キャラが写っている範囲だけの画像にする
//   3. 表示範囲をそろえる: 羽や武器を横に大きく広げた画像は、そのままだと枠に合わせて縮んで本人が小さくなる。
//      <img data-frame="左,上,幅,高さ">（画像に対する割合。lib/card_lib.php の STAND_FRAMES）があればその範囲だけを使う。
//      無いときも、横に広すぎれば（幅 / 高さ が MAX_ASPECT より大きい）、体のあたり（下の方に写っている部分の中心）を
//      中心にして縦長（TARGET_ASPECT）に切り詰める。切った端は、ぼかして自然に消えるようにする
// できた画像に差し替えると、CSS が枠の下端に合わせて大きく表示する。
// JavaScript が無い・失敗したときは元の画像のまま表示する
//
// 一覧のように画像が多いときは、<img data-cutout-size="480"> で処理する大きさを小さくする。
// どの画像も、読み込めた順に1枚ずつ処理する（ページが固まらないように）
(function () {
    'use strict';
    const MAX_SIZE = 1400;    // 処理する画像の最大の辺（大きすぎる画像は縮小して処理）
    const WHITE = 226;        // これより明るく、色味の少ない色を「背景の白」とみなす
    const FEATHER_LO = 160;   // 背景のすぐ内側で、この明るさから透かし始め、
    const FEATHER_HI = 238;   // この明るさで完全に透明にする（輪郭の白いにじみを消す）
    const PADDING = 0.02;     // 切り落とした後に残す余白（キャラの大きさに対する割合）
    const MAX_ASPECT = 1.1;   // 幅 / 高さ がこれより大きい立ち絵は、横を切り詰める（しゃがみ・大きな武器で 0.95 くらいのものは切らない）
    const TARGET_ASPECT = 0.74; // 切り詰めた後の 幅 / 高さ
    const FADE = 0.1;         // 切った端をぼかす幅（画像の幅に対する割合）

    const isWhite = (d, i) => {
        const r = d[i], g = d[i + 1], b = d[i + 2];
        const min = Math.min(r, g, b);
        return d[i + 3] > 200 && min >= WHITE && Math.max(r, g, b) - min < 28;
    };

    // 端から続いている白を透明にする
    function removeWhiteBackground(data, w, h) {
        const d = data.data;
        const corners = [0, w - 1, (h - 1) * w, h * w - 1];
        if (!corners.every((p) => isWhite(d, p * 4))) return; // 白い背景ではない（透明・色つき）

        const bg = new Uint8Array(w * h);
        const queue = new Int32Array(w * h);
        let head = 0, tail = 0;
        const push = (p) => {
            if (!bg[p] && isWhite(d, p * 4)) {
                bg[p] = 1;
                queue[tail++] = p;
            }
        };
        for (let x = 0; x < w; x++) { push(x); push((h - 1) * w + x); }
        for (let y = 0; y < h; y++) { push(y * w); push(y * w + w - 1); }
        while (head < tail) {
            const p = queue[head++];
            const x = p % w;
            if (x > 0) push(p - 1);
            if (x < w - 1) push(p + 1);
            if (p >= w) push(p - w);
            if (p < w * (h - 1)) push(p + w);
        }
        // 背景のすぐ内側（2ピクセル分）の明るい色は、輪郭のにじみ。明るいほど透かす
        const near = (mark, p, x) => (x > 0 && mark[p - 1]) || (x < w - 1 && mark[p + 1]) || (p >= w && mark[p - w]) || (p < w * (h - 1) && mark[p + w]);
        let band = bg;
        for (let pass = 0; pass < 2; pass++) {
            const next = new Uint8Array(w * h);
            for (let p = 0; p < w * h; p++) {
                if (bg[p] || band[p] === 2) continue;
                if (near(band, p, p % w)) {
                    next[p] = 2;
                    const i = p * 4;
                    const min = Math.min(d[i], d[i + 1], d[i + 2]);
                    const keep = Math.min(1, Math.max(0, (FEATHER_HI - min) / (FEATHER_HI - FEATHER_LO)));
                    d[i + 3] = Math.round(d[i + 3] * keep);
                }
            }
            for (let p = 0; p < w * h; p++) if (bg[p]) next[p] = 1;
            band = next;
        }
        for (let p = 0; p < w * h; p++) {
            if (bg[p]) d[p * 4 + 3] = 0;
        }
    }

    // 透明ではない部分の範囲（area を渡すと、その中だけを調べる）
    function contentBox(d, w, h, area) {
        const a = area || { x: 0, y: 0, w, h };
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = a.y; y < a.y + a.h; y++) {
            for (let x = a.x; x < a.x + a.w; x++) {
                if (d[(y * w + x) * 4 + 3] > 24) {
                    if (x < x0) x0 = x;
                    if (x > x1) x1 = x;
                    if (y < y0) y0 = y;
                    if (y > y1) y1 = y;
                }
            }
        }
        return x1 < 0 ? null : { x: x0, y: y0, w: x1 - x0 + 1, h: y1 - y0 + 1 };
    }

    // 体のあたりの横の中心: 下の方（足・胴）に写っている部分の重心。羽や広げた腕は上の方にあることが多い
    function bodyCenterX(d, w, box) {
        let sum = 0, count = 0;
        for (let y = box.y + Math.floor(box.h * 0.55); y < box.y + box.h; y++) {
            for (let x = box.x; x < box.x + box.w; x++) {
                if (d[(y * w + x) * 4 + 3] > 24) {
                    sum += x;
                    count++;
                }
            }
        }
        return count ? sum / count : box.x + box.w / 2;
    }

    // 表示範囲を決める。戻り値の cutLeft / cutRight は、キャラの一部を切ったか（その端をぼかす）
    function frameBox(img, d, w, h) {
        const full = contentBox(d, w, h);
        if (!full) return null;
        const f = (img.dataset.frame || '').split(',').map(Number);
        let box;
        if (f.length === 4 && f.every((v) => Number.isFinite(v))) {
            const area = {
                x: Math.max(0, Math.round(f[0] * w)), y: Math.max(0, Math.round(f[1] * h)),
            };
            area.w = Math.min(w - area.x, Math.round(f[2] * w));
            area.h = Math.min(h - area.y, Math.round(f[3] * h));
            box = contentBox(d, w, h, area) || full;
        } else if (full.w / full.h > MAX_ASPECT) {
            const tw = Math.round(full.h * TARGET_ASPECT);
            const cx = bodyCenterX(d, w, full);
            const x = Math.round(Math.min(Math.max(cx - tw / 2, full.x), full.x + full.w - tw));
            box = contentBox(d, w, h, { x, y: full.y, w: tw, h: full.h }) || full;
        } else {
            box = full;
        }
        box.cutLeft = box.x > full.x + 1;
        box.cutRight = box.x + box.w < full.x + full.w - 1;
        return box;
    }

    // 切った端を透明へぼかす
    function fadeEdges(ctx, cw, ch, left, right) {
        const fw = Math.round(cw * FADE);
        ctx.globalCompositeOperation = 'destination-out';
        if (left) {
            const g = ctx.createLinearGradient(0, 0, fw, 0);
            g.addColorStop(0, 'rgba(0,0,0,1)');
            g.addColorStop(1, 'rgba(0,0,0,0)');
            ctx.fillStyle = g;
            ctx.fillRect(0, 0, fw, ch);
        }
        if (right) {
            const g = ctx.createLinearGradient(cw - fw, 0, cw, 0);
            g.addColorStop(0, 'rgba(0,0,0,0)');
            g.addColorStop(1, 'rgba(0,0,0,1)');
            ctx.fillStyle = g;
            ctx.fillRect(cw - fw, 0, fw, ch);
        }
        ctx.globalCompositeOperation = 'source-over';
    }

    function cutout(img) {
        const size = Number(img.dataset.cutoutSize) || MAX_SIZE;
        const scale = Math.min(1, size / Math.max(img.naturalWidth, img.naturalHeight));
        const w = Math.max(1, Math.round(img.naturalWidth * scale));
        const h = Math.max(1, Math.round(img.naturalHeight * scale));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(img, 0, 0, w, h);
        const data = ctx.getImageData(0, 0, w, h); // 別のサイトの画像だとここで失敗する → 元の画像のまま
        removeWhiteBackground(data, w, h);
        const box = frameBox(img, data.data, w, h);
        if (!box) return Promise.resolve(null);
        ctx.putImageData(data, 0, 0);

        const pad = Math.round(Math.max(box.w, box.h) * PADDING);
        const out = document.createElement('canvas');
        // 切った端は余白をつけない（ぼかしで消える）。下（足元）にも余白をつけない
        const padL = box.cutLeft ? 0 : pad;
        const padR = box.cutRight ? 0 : pad;
        out.width = box.w + padL + padR;
        out.height = box.h + pad;
        const octx = out.getContext('2d');
        octx.drawImage(canvas, box.x, box.y, box.w, box.h, padL, pad, box.w, box.h);
        fadeEdges(octx, out.width, out.height, box.cutLeft, box.cutRight);
        return new Promise((resolve) => out.toBlob(resolve, 'image/png'));
    }

    // 1枚ずつ順に処理する
    let queue = Promise.resolve();
    const nextFrame = () => new Promise((r) => requestAnimationFrame(() => setTimeout(r, 0)));

    function apply(img) {
        if (img.dataset.cutoutQueued) return; // 2回処理しない
        img.dataset.cutoutQueued = '1';
        const done = () => img.classList.add('cut');
        const run = () => {
            queue = queue.then(nextFrame).then(() => {
                let job;
                try {
                    job = cutout(img);
                } catch (e) {
                    return done();
                }
                return job.then((blob) => {
                    if (!blob) return done();
                    img.addEventListener('load', done, { once: true });
                    img.src = URL.createObjectURL(blob);
                }, done);
            });
        };
        if (img.complete && img.naturalWidth) {
            run();
        } else {
            img.addEventListener('load', run, { once: true });
            img.addEventListener('error', done, { once: true });
        }
    }

    document.documentElement.classList.add('cutout-js');
    document.querySelectorAll('img.stand-cutout').forEach(apply);
    // 後から作った <img>（チーム編成の枠など）用
    window.standCutout = apply;
})();
