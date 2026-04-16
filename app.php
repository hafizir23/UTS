<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Aws\S3\S3Client;
use Dotenv\Dotenv;

if (is_file(__DIR__ . '/.env')) {
    Dotenv::createImmutable(__DIR__)->load();
}

date_default_timezone_set($_ENV['APP_TZ'] ?? 'Asia/Jakarta');

$env = $_ENV['APP_ENV'] ?? 'production';
if ($env === 'local') {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
} else {
    ini_set('display_errors', '0');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function env(string $key, mixed $default = null): mixed
{
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    if ($value === 'true') {
        return true;
    }
    if ($value === 'false') {
        return false;
    }

    return $value;
}

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function flash_get(): ?array
{
    if (!isset($_SESSION['_flash']) || !is_array($_SESSION['_flash'])) {
        return null;
    }
    $flash = $_SESSION['_flash'];
    unset($_SESSION['_flash']);
    return $flash;
}

function csrf_token(): string
{
    if (!isset($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['_csrf'];
}

function csrf_verify(?string $token): bool
{
    if (!isset($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        return false;
    }
    if ($token === null) {
        return false;
    }
    return hash_equals($_SESSION['_csrf'], $token);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = (string) env('DB_HOST', '');
    $port = (string) env('DB_PORT', '3306');
    $name = (string) env('DB_NAME', '');
    $user = (string) env('DB_USER', '');
    $pass = (string) env('DB_PASS', '');
    $charset = (string) env('DB_CHARSET', 'utf8mb4');

    if ($host === '' || $name === '' || $user === '') {
        throw new RuntimeException('Database config missing. Set DB_HOST, DB_NAME, DB_USER in .env');
    }

    $dsn = "mysql:host={$host};port={$port};dbname={$name};charset={$charset}";

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function s3_client(): S3Client
{
    static $client = null;
    if ($client instanceof S3Client) {
        return $client;
    }

    $region = (string) env('AWS_REGION', '');
    $key = (string) env('AWS_ACCESS_KEY_ID', '');
    $secret = (string) env('AWS_SECRET_ACCESS_KEY', '');

    if ($region === '' || $key === '' || $secret === '') {
        throw new RuntimeException('AWS config missing. Set AWS_REGION, AWS_ACCESS_KEY_ID, AWS_SECRET_ACCESS_KEY in .env');
    }

    $config = [
        'version' => 'latest',
        'region' => $region,
        'credentials' => [
            'key' => $key,
            'secret' => $secret,
        ],
    ];

    $endpoint = (string) env('AWS_S3_ENDPOINT', '');
    if ($endpoint !== '') {
        $config['endpoint'] = $endpoint;
        $config['use_path_style_endpoint'] = (bool) env('AWS_S3_USE_PATH_STYLE', false);
    }

    $client = new S3Client($config);
    return $client;
}

/**
 * @return array{key:string,contentType:string,originalName:string}
 */
function s3_upload_image(array $file): array
{
    $bucket = (string) env('AWS_S3_BUCKET', '');
    if ($bucket === '') {
        throw new RuntimeException('AWS_S3_BUCKET missing in .env');
    }

    if (!isset($file['tmp_name'], $file['name'], $file['error'], $file['size'])) {
        throw new RuntimeException('Invalid upload data.');
    }

    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed.');
    }

    $tmp = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        throw new RuntimeException('Potential file upload attack detected.');
    }

    $maxBytes = (int) env('UPLOAD_MAX_BYTES', 5 * 1024 * 1024);
    if ((int) $file['size'] > $maxBytes) {
        throw new RuntimeException('File too large.');
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string) $finfo->file($tmp);

    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];
    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG, PNG, or WEBP images are allowed.');
    }

    $prefix = (string) env('AWS_S3_PREFIX', 'reports/');
    if ($prefix !== '' && !str_ends_with($prefix, '/')) {
        $prefix .= '/';
    }

    $random = bin2hex(random_bytes(16));
    $datePath = date('Y/m/d');
    $key = $prefix . $datePath . '/' . $random . '.' . $allowed[$mime];

    $body = fopen($tmp, 'rb');
    if ($body === false) {
        throw new RuntimeException('Failed to read uploaded file.');
    }

    s3_client()->putObject([
        'Bucket' => $bucket,
        'Key' => $key,
        'Body' => $body,
        'ContentType' => $mime,
    ]);

    return [
        'key' => $key,
        'contentType' => $mime,
        'originalName' => (string) $file['name'],
    ];
}

function s3_presigned_url(string $key, ?int $expiresSeconds = null): string
{
    $bucket = (string) env('AWS_S3_BUCKET', '');
    if ($bucket === '' || $key === '') {
        return '';
    }

    $expires = $expiresSeconds ?? (int) env('S3_PRESIGN_EXPIRES', 900);

    $cmd = s3_client()->getCommand('GetObject', [
        'Bucket' => $bucket,
        'Key' => $key,
    ]);

    $request = s3_client()->createPresignedRequest($cmd, "+{$expires} seconds");
    return (string) $request->getUri();
}

function render_header(string $pageTitle, string $activePage): void
{
    $appName = (string) env('APP_NAME', 'Manajemen Persampahan');
    $fullTitle = $pageTitle !== '' ? ($pageTitle . ' · ' . $appName) : $appName;
    $flash = flash_get();

    ?>
    <!doctype html>
    <html lang="id">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title><?= e($fullTitle) ?></title>

      <link rel="preconnect" href="https://fonts.googleapis.com">
      <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
      <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;600;700&display=swap" rel="stylesheet">

      <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
      <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

      <style>
        :root{
          --app-bg:#f6f7fb;
          --app-card:#ffffff;
          --app-border:#e6e8f0;
          --app-text:#1f2937;
          --app-muted:#6b7280;
          --app-primary:#2563eb;
          --app-primary-600:#1d4ed8;
          --app-success:#16a34a;
          --app-danger:#dc2626;
        }
        html,body{height:100%;}
        body{
          font-family:"Public Sans",system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;
          background:var(--app-bg);
          color:var(--app-text);
        }
        .app-shell{min-height:100vh;}
        .sidebar{width:260px;background:#0f172a;color:#cbd5e1;}
        .sidebar .brand{color:#fff;font-weight:700;letter-spacing:.2px;}
        .sidebar a{color:#cbd5e1;text-decoration:none;}
        .sidebar a:hover{color:#fff;}
        .sidebar .nav-link{border-radius:10px;padding:.6rem .8rem;}
        .sidebar .nav-link.active{background:rgba(255,255,255,.10);color:#fff;}
        .content{flex:1;}
        .topbar{background:var(--app-card);border-bottom:1px solid var(--app-border);}
        .card{border:1px solid var(--app-border);box-shadow:0 1px 2px rgba(15,23,42,.04);}
        .table thead th{color:#374151;font-weight:600;border-bottom:1px solid var(--app-border) !important;}
        .form-control,.form-select{border:1px solid var(--app-border);}
        .btn-primary{background:var(--app-primary);border-color:var(--app-primary);}
        .btn-primary:hover{background:var(--app-primary-600);border-color:var(--app-primary-600);}
        .badge.bg-success{background:var(--app-success) !important;}
        .badge.bg-danger{background:var(--app-danger) !important;}
        .small-muted{color:var(--app-muted);}
      </style>
    </head>
    <body>
      <div class="app-shell d-flex">
        <aside class="sidebar d-none d-lg-flex flex-column p-3">
          <div class="d-flex align-items-center gap-2 mb-3">
            <div class="bg-white text-dark rounded-3 d-inline-flex align-items-center justify-content-center" style="width:40px;height:40px;">
              <i class="bi bi-recycle"></i>
            </div>
            <div>
              <div class="brand"><?= e($appName) ?></div>
              <div class="small" style="color:#94a3b8;">Dashboard</div>
            </div>
          </div>

          <nav class="nav nav-pills flex-column gap-1">
            <a class="nav-link <?= $activePage === 'dashboard' ? 'active' : '' ?>" href="index.php"><i class="bi bi-speedometer2 me-2"></i> Dashboard</a>
            <a class="nav-link <?= $activePage === 'reports' ? 'active' : '' ?>" href="reports.php"><i class="bi bi-flag me-2"></i> Laporan Sampah Liar</a>
            <a class="nav-link <?= $activePage === 'schedules' ? 'active' : '' ?>" href="schedules.php"><i class="bi bi-calendar2-week me-2"></i> Jadwal Pengangkutan</a>
            <a class="nav-link <?= $activePage === 'workers' ? 'active' : '' ?>" href="workers.php"><i class="bi bi-people me-2"></i> Monitoring Petugas</a>
          </nav>

          <div class="mt-auto pt-3 small" style="color:#94a3b8;">
            <div>PHP Native · Simple Pages</div>
            <div><?= e(date('Y')) ?></div>
          </div>
        </aside>

        <main class="content">
          <div class="topbar px-3 py-3 px-lg-4">
            <div class="d-flex align-items-center justify-content-between">
              <div>
                <div class="h5 mb-0"><?= e($pageTitle) ?></div>
                <div class="small-muted">Manajemen persampahan berbasis pelaporan, jadwal, dan petugas.</div>
              </div>
              <div class="d-flex align-items-center gap-2">
                <span class="badge text-bg-light border"><i class="bi bi-cloud me-1"></i> AWS Ready</span>
              </div>
            </div>
          </div>

          <div class="container-fluid px-3 px-lg-4 py-4">
            <?php if (is_array($flash)): ?>
              <div class="alert alert-<?= e((string) $flash['type']) ?> border" role="alert">
                <?= e((string) $flash['message']) ?>
              </div>
            <?php endif; ?>
    <?php
}

function render_footer(): void
{
    ?>
          </div>

          <div class="px-3 px-lg-4 pb-4 small" style="color:var(--app-muted);">
            <div class="d-flex justify-content-between flex-wrap gap-2">
              <div>© <?= e(date('Y')) ?> <?= e((string) env('APP_NAME', 'Manajemen Persampahan')) ?></div>
              <div>Solid colors · No gradients · Public Sans</div>
            </div>
          </div>
        </main>
      </div>

      <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
    </body>
    </html>
    <?php
}
