<?php

declare(strict_types=1);

require __DIR__ . '/app.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['_csrf'] ?? null)) {
        flash_set('danger', 'Sesi form tidak valid. Silakan coba lagi.');
        redirect('reports.php');
    }

    $title = trim((string) ($_POST['title'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $latRaw = trim((string) ($_POST['latitude'] ?? ''));
    $lngRaw = trim((string) ($_POST['longitude'] ?? ''));

    if ($title === '' || mb_strlen($title) < 3 || mb_strlen($title) > 120) {
        flash_set('danger', 'Judul wajib diisi (3-120 karakter).');
        redirect('reports.php');
    }

    if ($description === '' || mb_strlen($description) < 10 || mb_strlen($description) > 2000) {
        flash_set('danger', 'Deskripsi wajib diisi (10-2000 karakter).');
        redirect('reports.php');
    }

    $lat = filter_var($latRaw, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($lngRaw, FILTER_VALIDATE_FLOAT);
    if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
        flash_set('danger', 'Lokasi tidak valid. Pastikan latitude & longitude benar.');
        redirect('reports.php');
    }

    if (!isset($_FILES['photo'])) {
        flash_set('danger', 'Foto wajib diupload.');
        redirect('reports.php');
    }

    try {
        $upload = s3_upload_image($_FILES['photo']);
    } catch (Throwable $e) {
        $message = env('APP_ENV', 'production') === 'local'
            ? ('Gagal upload foto ke S3: ' . $e->getMessage())
            : 'Gagal upload foto ke S3. Pastikan konfigurasi AWS S3 benar.';
        flash_set('danger', $message);
        redirect('reports.php');
    }

    try {
        $pdo = db();
        $stmt = $pdo->prepare('INSERT INTO reports (title, description, latitude, longitude, photo_key, photo_original_name, created_at) VALUES (:title, :description, :latitude, :longitude, :photo_key, :photo_original_name, NOW())');
        $stmt->execute([
            ':title' => $title,
            ':description' => $description,
            ':latitude' => (string) $lat,
            ':longitude' => (string) $lng,
            ':photo_key' => $upload['key'],
            ':photo_original_name' => $upload['originalName'],
        ]);
    } catch (Throwable $e) {
        $message = env('APP_ENV', 'production') === 'local'
            ? ('DB error: ' . $e->getMessage())
            : 'Gagal menyimpan data laporan ke database.';
        flash_set('danger', $message);
        redirect('reports.php');
    }

    flash_set('success', 'Laporan berhasil dikirim.');
    redirect('reports.php');
}

$reports = [];
$dbError = '';

try {
    $pdo = db();
    $reports = $pdo->query('SELECT id, title, description, latitude, longitude, photo_key, photo_original_name, created_at FROM reports ORDER BY id DESC')->fetchAll();

    foreach ($reports as $i => $r) {
        $key = (string) ($r['photo_key'] ?? '');
        if ($key !== '') {
            try {
                $reports[$i]['photo_url'] = s3_presigned_url($key);
            } catch (Throwable) {
                $reports[$i]['photo_url'] = '';
            }
        } else {
            $reports[$i]['photo_url'] = '';
        }
    }
} catch (Throwable $e) {
    $dbError = env('APP_ENV', 'production') === 'local'
        ? ('DB error: ' . $e->getMessage())
        : 'Database belum siap / konfigurasi belum benar.';
}

render_header('Pelaporan Sampah Liar', 'reports');
?>

<?php if ($dbError !== ''): ?>
  <div class="alert alert-warning border" role="alert"><?= e($dbError) ?></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-lg-5">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Buat Laporan</div>
        <div class="small-muted">Isi detail lokasi dan upload foto (disimpan di AWS S3).</div>
      </div>
      <div class="card-body">
        <form method="post" enctype="multipart/form-data" class="vstack gap-3">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">

          <div>
            <label class="form-label">Judul</label>
            <input class="form-control" name="title" placeholder="Contoh: Tumpukan sampah di pinggir jalan" required maxlength="120">
          </div>

          <div>
            <label class="form-label">Deskripsi</label>
            <textarea class="form-control" name="description" rows="4" placeholder="Jelaskan kondisi, perkiraan volume, dan akses lokasi" required maxlength="2000"></textarea>
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label">Latitude</label>
              <input class="form-control" name="latitude" placeholder="-7.123456" required>
            </div>
            <div class="col-6">
              <label class="form-label">Longitude</label>
              <input class="form-control" name="longitude" placeholder="112.123456" required>
            </div>
          </div>

          <div>
            <label class="form-label">Foto</label>
            <input class="form-control" type="file" name="photo" accept="image/jpeg,image/png,image/webp" required>
            <div class="form-text">Format: JPG/PNG/WEBP · Maks <?= e((string) ((int) env('UPLOAD_MAX_BYTES', 5242880) / 1024 / 1024)) ?> MB</div>
          </div>

          <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit"><i class="bi bi-send me-1"></i> Kirim</button>
            <a class="btn btn-outline-secondary" href="reports.php">Reset</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-7">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Daftar Laporan</div>
        <div class="small-muted">Menampilkan semua laporan yang tersimpan di database (RDS).</div>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0 align-middle">
            <thead>
              <tr>
                <th style="width:70px;">ID</th>
                <th>Judul</th>
                <th style="width:160px;">Lokasi</th>
                <th style="width:140px;">Foto</th>
                <th style="width:170px;">Waktu</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($reports)): ?>
                <tr><td colspan="5" class="text-center py-4 small-muted">Belum ada laporan.</td></tr>
              <?php else: ?>
                <?php foreach ($reports as $r): ?>
                  <tr>
                    <td class="text-muted">#<?= e((string) $r['id']) ?></td>
                    <td>
                      <div class="fw-semibold"><?= e((string) $r['title']) ?></div>
                      <div class="small-muted text-truncate" style="max-width:340px;"><?= e((string) $r['description']) ?></div>
                    </td>
                    <td class="small">
                      <div><span class="text-muted">Lat:</span> <?= e((string) $r['latitude']) ?></div>
                      <div><span class="text-muted">Lng:</span> <?= e((string) $r['longitude']) ?></div>
                    </td>
                    <td>
                      <?php if (!empty($r['photo_url'])): ?>
                        <a class="btn btn-sm btn-outline-primary" href="<?= e((string) $r['photo_url']) ?>" target="_blank" rel="noopener">Lihat</a>
                      <?php else: ?>
                        <span class="small-muted">(N/A)</span>
                      <?php endif; ?>
                    </td>
                    <td class="small text-muted"><?= e((string) $r['created_at']) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<?php render_footer(); ?>
