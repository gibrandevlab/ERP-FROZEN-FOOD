import puppeteer from 'puppeteer-core';
import fs from 'fs';
import path from 'path';
import { execFileSync } from 'child_process';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const BASE_URL = process.env.APP_URL || 'http://127.0.0.1:8000';
const OUTPUT_RAW = path.join(__dirname, 'demo-raw.webm');
const OUTPUT_MP4 = path.join(__dirname, 'demo-toko-olahan-susu.mp4');

const BROWSER_PATHS = [
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    process.env.LOCALAPPDATA + '\\Google\\Chrome\\Application\\chrome.exe'
];

const FFMPEG_PATHS = [
    path.join(process.env.LOCALAPPDATA || '', 'Microsoft', 'WinGet', 'Packages', 'Gyan.FFmpeg_Microsoft.Winget.Source_8wekyb3d8bbwe', 'ffmpeg-9.1-full_build', 'bin', 'ffmpeg.exe'),
    path.join(process.env.LOCALAPPDATA || '', 'Microsoft', 'WinGet', 'Links', 'ffmpeg.exe'),
];

function findExecutable(candidates, fallbackCmd) {
    for (const p of candidates) {
        if (p && fs.existsSync(p)) return p;
    }
    return fallbackCmd;
}

const sleep = (ms) => new Promise(r => setTimeout(r, ms));

async function smoothScrollTo(page, targetY, durationMs = 700) {
    await page.evaluate(async (y, dur) => {
        const startY = window.scrollY;
        const diff = y - startY;
        const startTime = performance.now();
        await new Promise((resolve) => {
            function step(now) {
                const elapsed = now - startTime;
                const progress = Math.min(elapsed / dur, 1);
                const ease = progress < 0.5
                    ? 2 * progress * progress
                    : 1 - Math.pow(-2 * progress + 2, 2) / 2;
                window.scrollTo(0, startY + diff * ease);
                if (progress < 1) requestAnimationFrame(step);
                else resolve();
            }
            requestAnimationFrame(step);
        });
    }, targetY, durationMs);
}

async function hideFloatingAI(page) {
    await page.addStyleTag({
        content: `
            [x-ref="triggerBtn"],
            [wire\\:id] .fixed.z-40.touch-none {
                display: none !important;
                visibility: hidden !important;
            }
        `
    });
}

async function populateDemoDashboardNumbers(page) {
    await page.evaluate(() => {
        // Isi angka KPI Dashboard di DOM demo agar tidak tampil Rp 0 / 0
        const cards = document.querySelectorAll('.bg-white.rounded-lg');
        cards.forEach((card) => {
            const text = card.innerText || '';
            const bigNum = card.querySelector('p.text-2xl, p.text-3xl, .text-2xl.font-extrabold, .text-3xl.font-extrabold');
            if (!bigNum) return;

            if (text.includes('Stok Menipis')) {
                bigNum.textContent = '2';
                bigNum.classList.add('text-[#8c5a14]');
                const sub = card.querySelector('span.text-xs, p.text-xs');
                if (sub && sub.textContent.includes('Stok Aman')) {
                    sub.textContent = 'Perlu segera restock!';
                    sub.classList.add('text-[#8c5a14]', 'font-bold');
                }
            } else if (text.includes('Pemasukan Bulan Ini')) {
                bigNum.textContent = 'Rp 14.850.000';
            } else if (text.includes('Laba Kotor Bulan Ini')) {
                bigNum.textContent = 'Rp 6.650.000';
            } else if (text.includes('Pengeluaran Bulan Ini')) {
                bigNum.textContent = 'Rp 8.200.000';
            } else if (text.includes('PR Menunggu Review')) {
                bigNum.innerHTML = '2 <span class="text-sm font-bold text-[#71817f]">berkas</span>';
            }
        });

        // Tandai 2 produk teratas di "Stok Paling Kritis" sebagai menipis (< 10)
        const stockRows = Array.from(document.querySelectorAll('div')).filter(
            (el) => el.textContent.includes('Min:') && el.querySelector('span, p')
        );
        const qtyNodes = Array.from(document.querySelectorAll('span, p')).filter((el) =>
            /^\d+\s+(pack|pcs|box|dus|kg|liter)$/i.test(el.textContent.trim())
        );
        if (qtyNodes[0]) {
            qtyNodes[0].textContent = '6 pack';
            qtyNodes[0].style.color = '#b45309';
        }
        if (qtyNodes[1]) {
            qtyNodes[1].textContent = '8 pack';
            qtyNodes[1].style.color = '#b45309';
        }
    });
}

async function setCaption(page, badge, text) {
    await page.evaluate((b, t) => {
        let box = document.getElementById('__demo_caption');
        if (!box) {
            box = document.createElement('div');
            box.id = '__demo_caption';
            box.style.cssText = [
                'position:fixed', 'bottom:22px', 'left:50%', 'transform:translateX(-50%)',
                'z-index:999999', 'display:flex', 'align-items:center', 'gap:14px',
                'background:rgba(23,44,53,0.96)', 'color:#ffffff',
                'padding:16px 26px', 'border-radius:16px',
                'font-family:system-ui,-apple-system,sans-serif',
                'box-shadow:0 14px 36px rgba(0,0,0,0.35)',
                'border:2px solid rgba(255,255,255,0.16)',
                'max-width:92%', 'width:max-content'
            ].join(';');
            document.body.appendChild(box);
        }
        box.innerHTML = `
            <span style="background:#244e49;color:#e8efeb;font-weight:800;font-size:15px;padding:6px 12px;border-radius:10px;letter-spacing:0.5px;white-space:nowrap;flex-shrink:0;">${b}</span>
            <span style="font-size:23px;font-weight:700;line-height:1.3;letter-spacing:0.1px;">${t}</span>
        `;
    }, badge, text);
}

async function showCard(page, pill, title, subtitle) {
    await page.setContent(`
        <!DOCTYPE html>
        <html>
        <body style="margin:0;width:1280px;height:720px;background:#f5f6f3;display:flex;align-items:center;justify-content:center;font-family:system-ui,-apple-system,sans-serif;">
            <div style="max-width:900px;padding:56px 64px;background:#ffffff;border-radius:22px;border:1px solid #dce1de;box-shadow:0 18px 45px rgba(23,44,53,0.08);text-align:center;">
                <div style="display:inline-block;background:#e8efeb;color:#244e49;font-weight:800;font-size:15px;padding:8px 18px;border-radius:999px;letter-spacing:1px;text-transform:uppercase;margin-bottom:22px;">
                    ${pill}
                </div>
                <h1 style="margin:0 0 18px 0;font-size:44px;line-height:1.2;font-weight:800;color:#172c35;">
                    ${title}
                </h1>
                <p style="margin:0;font-size:24px;line-height:1.45;color:#52646a;font-weight:600;">
                    ${subtitle}
                </p>
            </div>
        </body>
        </html>
    `);
}

async function createVideo() {
    const executablePath = findExecutable(BROWSER_PATHS, null);
    if (!executablePath) throw new Error('Browser Edge/Chrome tidak ditemukan.');

    const ffmpegPath = findExecutable(FFMPEG_PATHS, 'ffmpeg');
    console.log(`[i] Browser: ${executablePath}`);
    console.log(`[i] FFmpeg : ${ffmpegPath}`);

    const browser = await puppeteer.launch({
        executablePath,
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox', '--window-size=1920,1080']
    });

    const page = await browser.newPage();
    await page.setViewport({ width: 1280, height: 720, deviceScaleFactor: 1.5 });

    // Login dulu sebelum mulai merekam
    console.log('[i] Login ke aplikasi...');
    await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle2' });
    const emailInput = await page.$('#email');
    if (emailInput) {
        await emailInput.type('admin@rizafrozenfood.test', { delay: 20 });
        await page.type('#password', 'password123', { delay: 20 });
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'networkidle2', timeout: 15000 }).catch(() => {}),
            page.click('button[type="submit"]')
        ]);
        await sleep(1500);
    }

    await showCard(
        page,
        'Demo Cepat • 35 Detik',
        'Cegah Stok Kosong & Barang Ketuker',
        'Cara pantau stok per lokasi, peringatan restock, dan jejak pengiriman dalam 4 layar.'
    );

    if (fs.existsSync(OUTPUT_RAW)) fs.unlinkSync(OUTPUT_RAW);

    console.log('[i] Mulai merekam video demo...');
    const recorder = await page.screencast({
        path: OUTPUT_RAW,
        ffmpegPath,
        fps: 30,
        quality: 10,
    });

    // Intro (2.5 detik)
    await sleep(2500);

    // 1. Dashboard (7.5 detik)
    console.log('  -> Scene 1: Dashboard KPI & Stok Menipis');
    await page.goto(`${BASE_URL}/dashboard`, { waitUntil: 'networkidle2' });
    await hideFloatingAI(page);
    await populateDemoDashboardNumbers(page);
    await setCaption(page, '1 / 4', 'Stok menipis & pengajuan restock langsung terlihat di depan');
    await sleep(2800);
    await smoothScrollTo(page, 680, 700);
    await setCaption(page, '1 / 4', 'Daftar produk stok kritis otomatis muncul paling atas');
    await sleep(3600);

    // 2. Stok per Lokasi (6.5 detik)
    console.log('  -> Scene 2: Stok per Lokasi');
    await page.goto(`${BASE_URL}/stok/lokasi`, { waitUntil: 'networkidle2' });
    await hideFloatingAI(page);
    await setCaption(page, '2 / 4', 'Cek isi stok per chiller / gudang sebelum iyain order masuk');
    await sleep(2600);
    await smoothScrollTo(page, 380, 650);
    await sleep(3000);

    // 3. SPK Prioritas Restock (5 detik) — langsung lompat ke Kritis/Perhatian/Aman
    console.log('  -> Scene 3: SPK Prioritas Restock');
    await page.goto(`${BASE_URL}/spk`, { waitUntil: 'networkidle2' });
    await hideFloatingAI(page);
    await smoothScrollTo(page, 210, 450);
    await setCaption(page, '3 / 4', 'Otomatis tandai barang Kritis, Perhatian, dan Aman');
    await sleep(2200);
    await smoothScrollTo(page, 650, 650);
    await sleep(2400);

    // 4. Histori Mutasi Stok (6.5 detik)
    console.log('  -> Scene 4: Histori Mutasi Stok');
    await page.goto(`${BASE_URL}/stok/histori`, { waitUntil: 'networkidle2' });
    await hideFloatingAI(page);
    await setCaption(page, '4 / 4', 'Barang keluar tercatat per invoice & nama staf — cegah ketuker');
    await sleep(2600);
    await smoothScrollTo(page, 350, 650);
    await sleep(3000);

    // Outro CTA Card (4.5 detik)
    console.log('  -> Outro CTA Card');
    await showCard(
        page,
        'Siap Coba di Toko Anda?',
        'Mau coba dengan 10 produk Anda?',
        'Balas chat ini — saya bantu siapkan demonya tanpa biaya langganan bulanan.'
    );
    await page.evaluate(() => document.body.offsetHeight);
    await sleep(4500);

    await recorder.stop();
    await browser.close();

    console.log('[i] Mengonversi ke MP4 siap WhatsApp (H.264 1080p tajam)...');
    execFileSync(ffmpegPath, [
        '-y',
        '-i', OUTPUT_RAW,
        '-c:v', 'libx264',
        '-preset', 'medium',
        '-crf', '16',
        '-pix_fmt', 'yuv420p',
        '-movflags', '+faststart',
        '-an',
        OUTPUT_MP4
    ], { stdio: 'inherit' });

    if (fs.existsSync(OUTPUT_RAW)) fs.unlinkSync(OUTPUT_RAW);

    const stats = fs.statSync(OUTPUT_MP4);
    const sizeMb = (stats.size / (1024 * 1024)).toFixed(2);
    console.log(`\n[✓] Video selesai dibuat: ${OUTPUT_MP4} (${sizeMb} MB)`);
}

createVideo().catch(err => {
    console.error('Fatal error:', err);
    process.exit(1);
});
