// キャラ詳細の立ち絵を、背景から切り抜いて大きく見せる
//
// 立ち絵の画像には、背景が白いもの（JPEG から変換した PNG など）と、透明なものがある。
//   1. 画像の四隅が白なら、端から続いている白い部分を透明にする（塗りつぶしと同じ考え方）。
//      キャラの中の白（目・服など）は、端から続いていないので残る
//   2. 透明な余白を切り落として、キャラが写っている範囲だけの画像にする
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

    // 透明ではない部分の範囲
    function contentBox(d, w, h) {
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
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
        const box = contentBox(data.data, w, h);
        if (!box) return Promise.resolve(null);
        ctx.putImageData(data, 0, 0);

        const pad = Math.round(Math.max(box.w, box.h) * PADDING);
        const out = document.createElement('canvas');
        out.width = box.w + pad * 2;
        out.height = box.h + pad; // 下（足元）には余白をつけない
        out.getContext('2d').drawImage(canvas, box.x, box.y, box.w, box.h, pad, pad, box.w, box.h);
        return new Promise((resolve) => out.toBlob(resolve, 'image/png'));
    }

    // 1枚ずつ順に処理する
    let queue = Promise.resolve();
    const nextFrame = () => new Promise((r) => requestAnimationFrame(() => setTimeout(r, 0)));

    function apply(img) {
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
})();
