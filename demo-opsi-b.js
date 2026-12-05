import puppeteer from 'puppeteer-core';
import fs from 'fs';

const BASE_URL = process.env.APP_URL || 'http://127.0.0.1:8000';

const BROWSER_PATHS = [
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
    process.env.LOCALAPPDATA + '\\Google\\Chrome\\Application\\chrome.exe'
];

function getExecutablePath() {
    for (const p of BROWSER_PATHS) {
        if (p && fs.existsSync(p)) return p;
    }
    throw new Error('Tidak ditemukan executable browser (Edge/Chrome).');
}

const sleep = (ms) => new Promise(r => setTimeout(r, ms));

async function smoothScrollTo(page, targetY, durationMs = 1200) {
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

async function showCountdown(page, seconds = 5) {
    await page.evaluate((sec) => {
        const el = document.createElement('div');
        el.id = '__demo_countdown';
        el.style.cssText = [
            'position:fixed', 'top:20px', 'right:20px', 'z-index:999999',
            'background:#172c35', 'color:#fff', 'padding:14px 22px',
            'border-radius:12px', 'font-family:sans-serif', 'font-weight:800',
            'font-size:18px', 'box-shadow:0 10px 25px rgba(0,0,0,0.25)'
        ].join(';');
        el.textContent = `Siap rekam layar... ${sec}`;
        document.body.appendChild(el);
    }, seconds);

    for (let i = seconds; i >= 1; i--) {
        await page.evaluate((n) => {
            const el = document.getElementById('__demo_countdown');
            if (el) el.textContent = `Mulai demo dalam ${n}... (Tekan Rekam Sekarang)`;
        }, i);
        await sleep(1000);
    }

    await page.evaluate(() => {
        const el = document.getElementById('__demo_countdown');
        if (el) el.remove();
    });
}

async function runDemo() {
    const executablePath = getExecutablePath();
    console.log(`[i] Membuka browser: ${executablePath}`);

    const browser = await puppeteer.launch({
        executablePath,
        headless: false,
        defaultViewport: null,
        args: ['--window-size=1366,768']
    });

    const page = (await browser.pages())[0];

    // 1. Login otomatis sebelum demo dimulai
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
    } else {
        console.log('[i] Sudah login atau dialihkan ke:', page.url());
    }

    // Pastikan mulai di /dashboard
    if (!page.url().includes('/dashboard')) {
        await page.goto(`${BASE_URL}/dashboard`, { waitUntil: 'networkidle2' });
        await sleep(1000);
    }

    console.log('\n[!] Browser siap! Silakan nyalakan rekam layar (Win+Alt+R / OBS / Snipping Tool).');
    await showCountdown(page, 5);

    // ── 00:00 - 00:15 : DASHBOARD ─────────────────────────────────────────────
    console.log('00:00 - 00:15 | [1/4] Dashboard: KPI Stok Menipis');
    await sleep(6500);
    await smoothScrollTo(page, 680, 1400);
    await sleep(7100);

    // ── 00:15 - 00:30 : STOK PER LOKASI ───────────────────────────────────────
    console.log('00:15 - 00:30 | [2/4] Stok per Lokasi');
    await page.goto(`${BASE_URL}/stok/lokasi`, { waitUntil: 'networkidle2' });
    await sleep(6000);
    await smoothScrollTo(page, 380, 1200);
    await sleep(6500);

    // ── 00:30 - 00:45 : SPK PRIORITAS RESTOCK ─────────────────────────────────
    console.log('00:30 - 00:45 | [3/4] SPK Prioritas Restock');
    await page.goto(`${BASE_URL}/spk`, { waitUntil: 'networkidle2' });
    await sleep(6000);
    await smoothScrollTo(page, 360, 1200);
    await sleep(6500);

    // ── 00:45 - 01:00 : HISTORI STOK ──────────────────────────────────────────
    console.log('00:45 - 01:00 | [4/4] Histori Mutasi Stok');
    await page.goto(`${BASE_URL}/stok/histori`, { waitUntil: 'networkidle2' });
    await sleep(6000);
    await smoothScrollTo(page, 350, 1200);
    await sleep(7000);

    console.log('\n[✓] Demo 1 menit selesai! Anda bisa hentikan rekam layar.');
    await sleep(3000);
    await browser.close();
}

runDemo().catch(err => {
    console.error('Error:', err);
    process.exit(1);
});
