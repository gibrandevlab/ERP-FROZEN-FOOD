@php
    $pameranJsPath = public_path('assets/pameran3d/js');
    $pameranJsImports = [
        'three' => 'https://cdn.jsdelivr.net/npm/three@0.170.0/build/three.module.js',
        'three/addons/' => 'https://cdn.jsdelivr.net/npm/three@0.170.0/examples/jsm/',
    ];

    foreach (glob($pameranJsPath . DIRECTORY_SEPARATOR . '*.js') ?: [] as $modulePath) {
        $moduleUrl = asset('assets/pameran3d/js/' . basename($modulePath));
        $pameranJsImports[$moduleUrl] = $moduleUrl . '?v=' . substr(sha1_file($modulePath), 0, 12);
    }

    $pameranCssPath = public_path('assets/pameran3d/css/virtual-space.css');
    $pameranMainJsPath = $pameranJsPath . DIRECTORY_SEPARATOR . 'main.js';
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#17343d">
    <title>KULKAS — Virtual Space 3D</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('assets/pameran3d/css/virtual-space.css') }}?v={{ substr(sha1_file($pameranCssPath), 0, 12) }}">
    <script type="importmap">
        {
            "imports": @json($pameranJsImports, JSON_UNESCAPED_SLASHES)
        }
    </script>
    <script>
        window.KULKAS_CONFIG = {{ \Illuminate\Support\Js::from(array_merge($boards, [
            'origin' => url('/'),
            'pameranAssets' => asset('assets/img/pameran'),
            'logoUrl' => asset('favicon.svg'),
            'musicUrl' => null,
            'featured' => $featured,
            'stockMatrix' => $stockMatrix,
            'routes' => [
                'katalog' => route('pameran.katalog'),
                'info' => route('pameran.info'),
                'stokLokasi' => route('pameran.stok-lokasi'),
                'stokHistori' => route('pameran.riwayat-transfer'),
                'forecast' => route('pameran.stok-menipis'),
                'pembukuan' => route('pameran.laba-rugi'),
            ],
        ])) }};
    </script>
</head>
<body>
    <canvas id="canvas3d" aria-label="Ruang pamer KULKAS dalam 3D"></canvas>

    <div id="loaderOverlay">
        <div class="spin"></div>
        <strong>Menyiapkan Virtual Space KULKAS...</strong>
    </div>

    <header class="hud-top">
        <div class="hud-brand glass">
            <img src="{{ asset('favicon.svg') }}" alt="">
            <div>
                <div class="hud-title">KULKAS Virtual Space</div>
                <div class="hud-sub">Frozen Food · Booth Experience</div>
            </div>
            <span class="badge"><span class="dot"></span> Pameran</span>
        </div>
        <nav class="hud-actions">
            <button class="btn glass" type="button" onclick="openInfoBoothModal()"><i class="bi bi-info-circle"></i><span class="lbl">Info</span></button>
            <button class="btn glass" type="button" onclick="openVideoDemoModal()"><i class="bi bi-play-circle"></i><span class="lbl">Video</span></button>
            <button class="btn glass" id="tourBtn" type="button" onclick="toggleAutoOrbit()"><i class="bi bi-arrow-repeat"></i><span class="lbl">Tur 360°</span></button>
            <button class="btn glass view-mode active" id="firstPersonBtn" type="button" onclick="setCameraMode('first-person')" aria-label="Gunakan sudut pandang orang pertama" aria-pressed="true"><i class="bi bi-person"></i><span class="lbl">First Person</span></button>
            <button class="btn glass view-mode" id="thirdPersonBtn" type="button" onclick="setCameraMode('third-person')" aria-label="Gunakan sudut pandang orang ketiga" aria-pressed="false"><i class="bi bi-person-video"></i><span class="lbl">Third Person</span></button>
            <button class="btn glass" type="button" onclick="toggleMusicBtn()" aria-label="Nyalakan atau matikan musik"><i id="soundIcon" class="bi bi-volume-up"></i></button>
            <button class="btn glass" id="guideBtn" type="button" onclick="toggleGuide(event)" aria-expanded="false"><i class="bi bi-question-circle"></i><span class="lbl">Panduan</span></button>
            <div class="guide" id="guidePopover">
                <h3>Jelajahi Virtual Space</h3>
                <div class="grow"><span>Gerakkan kamera</span><code>Mouse / geser</code></div>
                <div class="grow"><span>Berjalan</span><code>W A S D</code></div>
                <div class="grow"><span>Buka objek</span><code>Klik</code></div>
                <div class="grow"><span>Sudut pandang</span><code>First / Third</code></div>
                <div class="grow"><span>Ganti mode kursor</span><code>Ctrl + Shift</code></div>
                <p class="gnote">Klik objek 3D untuk melihat katalog, stok, dan informasi booth.</p>
            </div>
        </nav>
    </header>

    <button id="modeBadge" type="button" onclick="toggleMode()"></button>
    <div id="crosshair"></div>
    <div id="hoverTooltip"></div>
    <button id="focusQuickZoom" type="button" onclick="triggerFocusedMediaZoom()">
        <i class="bi bi-zoom-in"></i><span id="focusQuickZoomLabel">Lihat gambar</span>
    </button>

    <nav class="hud-bottom glass" aria-label="Sudut pandang">
        <button class="cam active" type="button" onclick="flyTo('overview', this)"><i class="bi bi-bounding-box"></i> Ikhtisar</button>
        <button class="cam" type="button" onclick="flyTo('customer', this)"><i class="bi bi-tablet"></i> Katalog</button>
        <button class="cam" type="button" onclick="flyTo('pos', this)"><i class="bi bi-shop"></i> Booth</button>
        <button class="cam" type="button" onclick="flyTo('kds', this)"><i class="bi bi-display"></i> Stok</button>
        <button class="cam" type="button" onclick="flyTo('bom', this)"><i class="bi bi-snow"></i> Cold Storage</button>
        <button class="cam" type="button" onclick="flyTo('totem', this)"><i class="bi bi-bar-chart"></i> Laba/Rugi</button>
    </nav>

    <div id="startOverlay">
        <section class="start-card">
            <span class="badge"><span class="dot"></span> KULKAS Virtual Space</span>
            <h2>Selamat datang di booth KULKAS</h2>
            <p>Jelajahi katalog produk frozen food, informasi booth, stok, dan fasilitas pameran dalam ruang 3D interaktif.</p>
            <div class="start-actions">
                <button class="btn btn-cta" type="button" onclick="enterExperience()"><i class="bi bi-box-arrow-in-right"></i> Jelajahi sekarang</button>
                <button class="btn" type="button" onclick="enterExperience(false); playCinematic()"><i class="bi bi-camera-reels"></i> Putar cerita</button>
            </div>
        </section>
    </div>

    <div id="liveModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <section class="shell">
            <header class="mhead">
                <div class="mtitle"><i class="bi bi-window"></i><span id="modalTitle">Informasi Booth</span></div>
                <div class="mswitch">
                    <button class="pill" data-g="customer_group" data-mod="preorder" type="button" onclick="switchModalModule('preorder')">Katalog</button>
                    <button class="pill" data-g="customer_group" data-mod="qris" type="button" onclick="switchModalModule('qris')">Info Booth</button>
                    <button class="pill" data-g="customer_group" data-mod="track" type="button" onclick="switchModalModule('track')">Stok</button>
                    <button class="pill" data-g="pos_group" data-mod="pos" type="button" onclick="switchModalModule('pos')">Stok Booth</button>
                    <button class="pill" data-g="pos_group" data-mod="history" type="button" onclick="switchModalModule('history')">Transfer</button>
                    <button class="pill" data-g="pylon_group" data-mod="forecast" type="button" onclick="switchModalModule('forecast')">Stok Menipis</button>
                    <button class="pill" data-g="pylon_group" data-mod="finance" type="button" onclick="switchModalModule('finance')">Laba/Rugi</button>
                </div>
                <div class="mswitch">
                    <a class="pill" id="modalNewTab" href="#" target="_blank" rel="noopener">Buka tab baru</a>
                    <button class="mclose" type="button" onclick="closeLiveModal()" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
                </div>
            </header>
            <iframe id="modalFrame" src="about:blank" title="Informasi pameran"></iframe>
        </section>
    </div>

    <div id="infoBoothModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="infoTitle">
        <section class="shell aux">
            <header class="mhead">
                <div class="mtitle" id="infoTitle"><i class="bi bi-snow"></i> KULKAS — Frozen Food</div>
                <button class="mclose" type="button" onclick="closeAuxModals()" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </header>
            <div class="abody">
                <div class="logos"><img src="{{ asset('favicon.svg') }}" alt="KULKAS"></div>
                <article class="card">
                    <h3>Selamat datang di booth KULKAS</h3>
                    <p>Jelajahi pilihan produk frozen food dan lihat informasi stok serta aktivitas booth melalui objek interaktif di ruang pamer.</p>
                </article>
                <div class="foot">
                    <button class="pill" type="button" onclick="closeAuxModals(); switchModalModule('preorder')"><i class="bi bi-grid"></i> Lihat katalog produk</button>
                    <button class="pill" type="button" onclick="closeAuxModals(); switchModalModule('qris')"><i class="bi bi-shop"></i> Informasi booth</button>
                </div>
            </div>
        </section>
    </div>

    <div id="videoDemoModal" class="modal" role="dialog" aria-modal="true" aria-label="Video demo KULKAS">
        <section class="shell aux">
            <header class="mhead">
                <div class="mtitle"><i class="bi bi-play-circle"></i> Video Demo KULKAS</div>
                <button class="mclose" type="button" onclick="closeAuxModals()" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
            </header>
            <div class="abody"><div class="vid" id="videoDemoContainer"></div></div>
        </section>
    </div>

    <div id="mediaPreviewModal" class="modal" role="dialog" aria-modal="true" aria-labelledby="mediaPreviewTitle">
        <section class="shell aux">
            <header class="mhead">
                <div class="mtitle" id="mediaPreviewTitle">Materi Pameran</div>
                <div class="mswitch">
                    <button class="pill" id="btnSwitchXBanner" type="button" onclick="openMediaPreview('xbanner')">X-Banner</button>
                    <button class="pill" id="btnSwitchFlyer" type="button" onclick="openMediaPreview('flyer')">Flyer</button>
                    <button class="pill" id="btnToggleZoom" type="button" onclick="toggleMediaZoom()"><i class="bi bi-search"></i> Zoom 1.65x</button>
                    <a class="pill" id="mediaRawLink" href="#" target="_blank" rel="noopener">Buka gambar</a>
                    <button class="mclose" type="button" onclick="closeAuxModals()" aria-label="Tutup"><i class="bi bi-x-lg"></i></button>
                </div>
            </header>
            <div class="abody"><div class="pstage" id="previewStage"><img id="previewImg" src="" alt="Materi pameran"></div></div>
        </section>
    </div>

    <div id="cineFade"></div>
    <div id="cineBars"><span class="top"></span><span class="bot"></span></div>
    <button id="cineSkip" class="btn glass" type="button" onclick="stopCinematic()">Lewati cerita</button>
    <section id="cineBubble" class="hidden" aria-live="polite">
        <div class="cb-avatar"><i class="bi bi-person"></i></div>
        <div class="cb-body">
            <div class="cb-name">Penjaga Booth <span class="cb-tag" id="cineTag"></span></div>
            <div class="cb-text" id="cineText"></div>
            <button class="btn btn-cta" id="cineEnd" type="button" onclick="finishCinematic()">Jelajahi sekarang</button>
        </div>
    </section>

    <script type="module" src="{{ asset('assets/pameran3d/js/main.js') }}?v={{ substr(sha1_file($pameranMainJsPath), 0, 12) }}"></script>
</body>
</html>
