// キャラ詳細の立ち絵を、枠に対して大きく表示する
//
// 立ち絵の画像は、キャラの周りに余白（白や透明）が多いものがある。
// 画像を読み込んで「キャラが写っている範囲」（背景ではない部分）を調べ、
// その範囲が枠いっぱいになるように拡大する。
//   - 細長いキャラは横幅が枠いっぱいになるまで拡大し、足元側を切り落とす（上から 65% 以上は必ず残す）
//   - 横に長いキャラは高さが枠いっぱいになるまで拡大し、左右を切り落とす
//   - どちらも上端（頭）に合わせるので、顔は切れない
// JavaScript が無いときは CSS（object-fit: cover・上端合わせ）で表示される
(function () {
    'use strict';
    const ANALYZE_SIZE = 240;   // 調べるときに縮小するサイズ（速さのため）
    const MARGIN = 0.04;        // 上に残す余白（枠の高さに対する割合）
    const MIN_VISIBLE = 0.65;   // キャラの高さのうち、最低でもこの割合（上から）は表示する

    function isBackground(d, i) {
        const a = d[i + 3];
        if (a < 24) return true;                                  // 透明
        return d[i] > 238 && d[i + 1] > 238 && d[i + 2] > 238;   // 白に近い
    }

    // 背景ではない部分の範囲（元の画像の座標）。見つからなければ null
    function contentBox(img) {
        const scale = Math.min(1, ANALYZE_SIZE / Math.max(img.naturalWidth, img.naturalHeight));
        const w = Math.max(1, Math.round(img.naturalWidth * scale));
        const h = Math.max(1, Math.round(img.naturalHeight * scale));
        const canvas = document.createElement('canvas');
        canvas.width = w;
        canvas.height = h;
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        ctx.drawImage(img, 0, 0, w, h);
        let d;
        try {
            d = ctx.getImageData(0, 0, w, h).data;
        } catch (e) {
            return null; // 別のサイトの画像などで読めないとき
        }
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
                if (!isBackground(d, (y * w + x) * 4)) {
                    if (x < x0) x0 = x;
                    if (x > x1) x1 = x;
                    if (y < y0) y0 = y;
                    if (y > y1) y1 = y;
                }
            }
        }
        if (x1 < 0) return null;
        return { x: x0 / scale, y: y0 / scale, w: (x1 - x0 + 1) / scale, h: (y1 - y0 + 1) / scale };
    }

    function fit(img) {
        const frame = img.parentElement;
        const box = contentBox(img);
        if (!box) return;
        const W = frame.clientWidth;
        const H = frame.clientHeight;
        const usable = H * (1 - MARGIN);
        const byHeight = usable / box.h;          // 頭から足まで入る大きさ
        const byWidth = W / box.w;                // 横幅が枠いっぱいになる大きさ
        const limit = usable / (box.h * MIN_VISIBLE);
        // 大きいほうに合わせる（枠いっぱいに）。ただし足元を切り落としすぎない
        const s = Math.min(Math.max(byHeight, byWidth), limit);
        const width = img.naturalWidth * s;
        const height = img.naturalHeight * s;
        // 横はキャラの中心を枠の中心に。はみ出す分は切り落とされる
        let left = W / 2 - (box.x + box.w / 2) * s;
        // キャラが枠より細ければ、画像の端が枠の内側に入らないように寄せる（余白が偏らないように）
        if (width >= W) {
            left = Math.min(0, Math.max(W - width, left));
        }
        const top = H * MARGIN - box.y * s;
        Object.assign(img.style, {
            position: 'absolute', maxWidth: 'none', objectFit: 'fill',
            width: `${width}px`, height: `${height}px`, left: `${left}px`, top: `${top}px`,
        });
        img.classList.add('fitted');
    }

    function apply(img) {
        if (img.complete && img.naturalWidth) {
            fit(img);
        } else {
            img.addEventListener('load', () => fit(img), { once: true });
        }
    }

    const images = [...document.querySelectorAll('img.stand-fit')];
    images.forEach(apply);
    // 画面の幅が変わったら（スマホの回転など）合わせ直す
    let timer;
    window.addEventListener('resize', () => {
        clearTimeout(timer);
        timer = setTimeout(() => images.forEach(img => img.complete && fit(img)), 150);
    });
})();
