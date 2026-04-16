<?php

declare(strict_types=1);

require __DIR__ . '/app.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['_csrf'] ?? null)) {
        flash_set('danger', 'Sesi form tidak valid. Silakan coba lagi.');
        redirect('workers.php');
    }

    $action = (string) ($_POST['action'] ?? '');

    try {
        $pdo = db();

        if ($action === 'create') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $phone = trim((string) ($_POST['phone'] ?? ''));

            if ($name === '' || mb_strlen($name) < 3 || mb_strlen($name) > 120) {
                flash_set('danger', 'Nama petugas wajib diisi (3-120 karakter).');
                redirect('workers.php');
            }

            if ($phone !== '' && mb_strlen($phone) > 30) {
                flash_set('danger', 'No. HP terlalu panjang (maks 30 karakter).');
                redirect('workers.php');
            }

            $stmt = $pdo->prepare('INSERT INTO workers (name, phone, is_active, created_at, updated_at) VALUES (:name, :phone, 1, NOW(), NOW())');
            $stmt->execute([
                ':name' => $name,
                ':phone' => $phone !== '' ? $phone : null,
            ]);

            flash_set('success', 'Petugas berhasil ditambahkan.');
            redirect('workers.php');
        }

        if ($action === 'set_status') {
            $idRaw = (string) ($_POST['id'] ?? '');
            $isActiveRaw = (string) ($_POST['is_active'] ?? '0');

            if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
                flash_set('danger', 'ID petugas tidak valid.');
                redirect('workers.php');
            }

            $active = $isActiveRaw === '1';

            $stmt = $pdo->prepare('UPDATE workers SET is_active = :active, updated_at = NOW() WHERE id = :id');
            $stmt->execute([
                ':active' => $active ? 1 : 0,
                ':id' => (int) $idRaw,
            ]);

            flash_set('success', 'Status petugas berhasil diperbarui.');
            redirect('workers.php');
        }

        flash_set('danger', 'Aksi tidak dikenali.');
        redirect('workers.php');
    } catch (Throwable $e) {
        $message = env('APP_ENV', 'production') === 'local'
            ? ('DB error: ' . $e->getMessage())
            : 'Gagal memproses data petugas.';
        flash_set('danger', $message);
        redirect('workers.php');
    }
}

$workers = [];
$dbError = '';

try {
    $pdo = db();
    $workers = $pdo->query('SELECT id, name, phone, is_active, created_at, updated_at FROM workers ORDER BY id DESC')->fetchAll();
} catch (Throwable $e) {
    $dbError = env('APP_ENV', 'production') === 'local'
        ? ('DB error: ' . $e->getMessage())
        : 'Database belum siap / konfigurasi belum benar.';
}

render_header('Monitoring Petugas Kebersihan', 'workers');
?>

<?php if ($dbError !== ''): ?>
  <div class="alert alert-warning border" role="alert"><?= e($dbError) ?></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-lg-4">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Tambah Petugas</div>
        <div class="small-muted">Daftarkan petugas untuk kebutuhan penjadwalan.</div>
      </div>
      <div class="card-body">
        <form method="post" class="vstack gap-3">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="create">

          <div>
            <label class="form-label">Nama</label>
            <input class="form-control" name="name" required maxlength="120" placeholder="Contoh: Budi Santoso">
          </div>

          <div>
            <label class="form-label">No. HP (opsional)</label>
            <input class="form-control" name="phone" maxlength="30" placeholder="08xxxxxxxxxx">
          </div>

          <button class="btn btn-primary" type="submit"><i class="bi bi-person-plus me-1"></i> Tambah</button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-8">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Daftar Petugas</div>
        <div class="small-muted">Status aktif/nonaktif dapat diubah.</div>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0 align-middle">
            <thead>
              <tr>
                <th>Nama</th>
                <th style="width:160px;">Kontak</th>
                <th style="width:120px;">Status</th>
                <th style="width:160px;"></th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($workers)): ?>
                <tr><td colspan="4" class="text-center py-4 small-muted">Belum ada petugas.</td></tr>
              <?php else: ?>
                <?php foreach ($workers as $w): ?>
                  <?php $active = (int) ($w['is_active'] ?? 0) === 1; ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e((string) $w['name']) ?></div>
                      <div class="small-muted">ID #<?= e((string) $w['id']) ?></div>
                    </td>
                    <td class="text-muted"><?= e((string) ($w['phone'] ?? '')) ?></td>
                    <td>
                      <?php if ($active): ?>
                        <span class="badge bg-success">Aktif</span>
                      <?php else: ?>
                        <span class="badge bg-danger">Nonaktif</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end">
                      <form method="post" class="d-inline">
                        <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="set_status">
                        <input type="hidden" name="id" value="<?= e((string) $w['id']) ?>">
                        <input type="hidden" name="is_active" value="<?= $active ? '0' : '1' ?>">
                        <button class="btn btn-sm <?= $active ? 'btn-outline-danger' : 'btn-outline-success' ?>" type="submit">
                          <?= $active ? 'Nonaktifkan' : 'Aktifkan' ?>
                        </button>
                      </form>
                    </td>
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
