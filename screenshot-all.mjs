import puppeteer from 'puppeteer-core';
import fs from 'fs';
import path from 'path';

const BASE_URL = 'http://127.0.0.1:8000';
const OUT_DIR = path.resolve('screenshot-hasil');

const BROWSER_PATHS = [
    'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Microsoft\\Edge\\Application\\msedge.exe',
    'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe',
    'C:\\Program Files (x86)\\Google\\Chrome\\Application\\chrome.exe',
];

function findBrowser() {
    for (const p of BROWSER_PATHS) {
        if (fs.existsSync(p)) return p;
    }
    throw new Error('Browser Edge/Chrome tidak ditemukan.');
}

const PAGES = [
    { name: '01-dashboard', path: '/dashboard', scrollY: 260 },
    { name: '02-chatbot', path: '/chat', isChat: true },
    { name: '03-spk-restok', path: '/spk' },
    { name: '04-forecast-restok', path: '/forecast', scrollY: 420 },
    { name: '05-history-transaksi', path: '/pembukuan/histori' },
    { name: '06-transaksi', path: '/pembukuan' },
    { name: '07-penggunaan-token-ai', path: '/admin/token-usage', scrollY: 380 },
    { name: '08-mutasi-stok', path: '/stok/histori' },
];

const VIEWPORTS = [
    { label: 'laptop', width: 1366, height: 768, isMobile: false, hasTouch: false, deviceScaleFactor: 2 },
    { label: 'mobile', width: 390, height: 844, isMobile: true, hasTouch: true, deviceScaleFactor: 2 },
];

async function login(page) {
    await page.goto(`${BASE_URL}/login`, { waitUntil: 'networkidle2' });
    const emailInput = await page.$('#email');
    if (emailInput) {
        await emailInput.type('admin@rizafrozenfood.test', { delay: 15 });
        await page.type('#password', 'password123', { delay: 15 });
        await Promise.all([
            page.waitForNavigation({ waitUntil: 'networkidle2' }),
            page.click('button[type="submit"]'),
        ]);
    }
}

async function openLatestChat(page) {
    // Klik item percakapan terbaru di sidebar (menggunakan wire:click="selectConversation(...)")
    const convBtn = await page.$('[wire\\:click*="selectConversation"]');
    if (convBtn) {
        await convBtn.click();
        await new Promise((r) => setTimeout(r, 1500));
    }
    // Scroll container chat ke paling bawah agar jawaban terakhir terlihat
    await page.evaluate(() => {
        const containers = document.querySelectorAll('.overflow-y-auto, [x-ref="chatContainer"], main');
        containers.forEach((el) => {
            if (el.scrollHeight > el.clientHeight) {
                el.scrollTop = el.scrollHeight;
            }
        });
        window.scrollTo(0, document.body.scrollHeight);
    });
}

async function main() {
    fs.mkdirSync(OUT_DIR, { recursive: true });
    const executablePath = findBrowser();
    console.log(`[i] Menggunakan browser: ${executablePath}`);

    const browser = await puppeteer.launch({
        executablePath,
        headless: true,
        args: ['--no-sandbox', '--disable-setuid-sandbox'],
    });

    try {
        const page = await browser.newPage();
        await page.setViewport({ width: 1366, height: 768 });
        await login(page);
        console.log('[i] Login berhasil.');

        for (const vp of VIEWPORTS) {
            await page.setViewport({
                width: vp.width,
                height: vp.height,
                isMobile: vp.isMobile,
                hasTouch: vp.hasTouch,
                deviceScaleFactor: vp.deviceScaleFactor,
            });

            for (const item of PAGES) {
                const url = `${BASE_URL}${item.path}`;
                console.log(`[i] Mengambil screenshot (${vp.label}): ${url}`);
                await page.goto(url, { waitUntil: 'networkidle2', timeout: 30000 });
                await new Promise((r) => setTimeout(r, 1500));

                // Sembunyikan tombol floating chatbot di mode HP saat screenshot (tanpa menghapus dari kode)
                if (vp.isMobile) {
                    await page.addStyleTag({
                        content: `
                            .fixed.z-40.touch-none {
                                display: none !important;
                            }
                        `,
                    });
                }

                if (item.isChat && !vp.isMobile) {
                    await openLatestChat(page);
                    await new Promise((r) => setTimeout(r, 800));
                }

                const outFile = path.join(OUT_DIR, `${item.name}-${vp.label}.png`);
                await page.screenshot({ path: outFile, fullPage: true });
                console.log(`    -> Tersimpan: ${outFile}`);
            }
        }
    } finally {
        await browser.close();
    }
    console.log('[✓] Semua screenshot selesai.');
}

main().catch((err) => {
    console.error(err);
    process.exit(1);
});
