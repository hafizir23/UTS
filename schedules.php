<?php

declare(strict_types=1);

require __DIR__ . '/app.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST['_csrf'] ?? null)) {
        flash_set('danger', 'Sesi form tidak valid. Silakan coba lagi.');
        redirect('schedules.php');
    }

    $action = (string) ($_POST['action'] ?? 'create');

    $title = trim((string) ($_POST['title'] ?? ''));
    $area = trim((string) ($_POST['area'] ?? ''));
    $pickupDate = trim((string) ($_POST['pickup_date'] ?? ''));
    $pickupTime = trim((string) ($_POST['pickup_time'] ?? ''));
    $status = trim((string) ($_POST['status'] ?? 'planned'));
    $notes = trim((string) ($_POST['notes'] ?? ''));
    $workerId = trim((string) ($_POST['worker_id'] ?? ''));

    if ($workerId !== '' && (!ctype_digit($workerId) || (int) $workerId <= 0)) {
        flash_set('danger', 'Petugas tidak valid.');
        redirect('schedules.php');
    }

    if ($title === '' || mb_strlen($title) < 3 || mb_strlen($title) > 120) {
        flash_set('danger', 'Judul jadwal wajib diisi (3-120 karakter).');
        redirect('schedules.php');
    }

    $dt = DateTime::createFromFormat('Y-m-d', $pickupDate);
    if (!$dt || $dt->format('Y-m-d') !== $pickupDate) {
        flash_set('danger', 'Tanggal pengangkutan tidak valid.');
        redirect('schedules.php');
    }

    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $pickupTime)) {
        flash_set('danger', 'Jam pengangkutan tidak valid (HH:MM).');
        redirect('schedules.php');
    }

    $allowedStatus = ['planned', 'completed'];
    if (!in_array($status, $allowedStatus, true)) {
        $status = 'planned';
    }

    $workerIdDb = $workerId !== '' ? (int) $workerId : null;
    $notesDb = $notes !== '' ? $notes : null;

    try {
        $pdo = db();

        if ($action === 'update') {
            $idRaw = (string) ($_POST['id'] ?? '');
            if ($idRaw === '' || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
                flash_set('danger', 'ID jadwal tidak valid.');
                redirect('schedules.php');
            }
            $id = (int) $idRaw;

            $stmt = $pdo->prepare('UPDATE schedules SET title = :title, area = :area, pickup_date = :pickup_date, pickup_time = :pickup_time, status = :status, notes = :notes, worker_id = :worker_id, updated_at = NOW() WHERE id = :id');
            $stmt->execute([
                ':title' => $title,
                ':area' => $area,
                ':pickup_date' => $pickupDate,
                ':pickup_time' => $pickupTime,
                ':status' => $status,
                ':notes' => $notesDb,
                ':worker_id' => $workerIdDb,
                ':id' => $id,
            ]);

            flash_set('success', 'Jadwal berhasil diperbarui.');
            redirect('schedules.php');
        }

        $stmt = $pdo->prepare('INSERT INTO schedules (title, area, pickup_date, pickup_time, status, notes, worker_id, created_at, updated_at) VALUES (:title, :area, :pickup_date, :pickup_time, :status, :notes, :worker_id, NOW(), NOW())');
        $stmt->execute([
            ':title' => $title,
            ':area' => $area,
            ':pickup_date' => $pickupDate,
            ':pickup_time' => $pickupTime,
            ':status' => $status,
            ':notes' => $notesDb,
            ':worker_id' => $workerIdDb,
        ]);

        flash_set('success', 'Jadwal berhasil ditambahkan.');
        redirect('schedules.php');
    } catch (Throwable $e) {
        $message = env('APP_ENV', 'production') === 'local'
            ? ('DB error: ' . $e->getMessage())
            : 'Gagal menyimpan jadwal.';
        flash_set('danger', $message);
        redirect('schedules.php');
    }
}

$editSchedule = null;
$dbError = '';
$workers = [];
$schedules = [];

try {
    $pdo = db();

    if (isset($_GET['edit']) && is_string($_GET['edit']) && ctype_digit($_GET['edit']) && (int) $_GET['edit'] > 0) {
        $stmt = $pdo->prepare('SELECT id, title, area, pickup_date, pickup_time, status, notes, worker_id FROM schedules WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $_GET['edit']]);
        $row = $stmt->fetch();
        $editSchedule = $row !== false ? $row : null;
    }

    $workers = $pdo->query('SELECT id, name, phone, is_active FROM workers ORDER BY id DESC')->fetchAll();

    $schedules = $pdo->query(
        'SELECT s.id, s.title, s.area, s.pickup_date, s.pickup_time, s.status, s.notes, s.worker_id, w.name AS worker_name '
        . 'FROM schedules s LEFT JOIN workers w ON w.id = s.worker_id '
        . 'ORDER BY s.pickup_date DESC, s.pickup_time DESC, s.id DESC'
    )->fetchAll();
} catch (Throwable $e) {
    $dbError = env('APP_ENV', 'production') === 'local'
        ? ('DB error: ' . $e->getMessage())
        : 'Database belum siap / konfigurasi belum benar.';
}

$isEdit = is_array($editSchedule);

render_header('Jadwal Pengangkutan Sampah', 'schedules');
?>

<?php if ($dbError !== ''): ?>
  <div class="alert alert-warning border" role="alert"><?= e($dbError) ?></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-lg-5">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold"><?= $isEdit ? 'Edit Jadwal' : 'Tambah Jadwal' ?></div>
        <div class="small-muted">Kelola jadwal pengangkutan: tambah dan edit data.</div>
      </div>
      <div class="card-body">
        <form method="post" class="vstack gap-3">
          <input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>">
          <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
          <?php if ($isEdit): ?>
            <input type="hidden" name="id" value="<?= e((string) $editSchedule['id']) ?>">
          <?php endif; ?>

          <div>
            <label class="form-label">Judul</label>
            <input class="form-control" name="title" required maxlength="120" value="<?= e((string) ($editSchedule['title'] ?? '')) ?>" placeholder="Contoh: Pengangkutan RW 03">
          </div>

          <div>
            <label class="form-label">Area</label>
            <input class="form-control" name="area" maxlength="120" value="<?= e((string) ($editSchedule['area'] ?? '')) ?>" placeholder="Contoh: Kel. Sukamaju">
          </div>

          <div class="row g-2">
            <div class="col-6">
              <label class="form-label">Tanggal</label>
              <input class="form-control" type="date" name="pickup_date" required value="<?= e((string) ($editSchedule['pickup_date'] ?? '')) ?>">
            </div>
            <div class="col-6">
              <label class="form-label">Jam</label>
              <input class="form-control" type="time" name="pickup_time" required value="<?= e((string) ($editSchedule['pickup_time'] ?? '')) ?>">
            </div>
          </div>

          <div>
            <label class="form-label">Petugas</label>
            <select class="form-select" name="worker_id">
              <option value="">(Tidak ditentukan)</option>
              <?php foreach ($workers as $w): ?>
                <option value="<?= e((string) $w['id']) ?>" <?= (string) ($editSchedule['worker_id'] ?? '') === (string) $w['id'] ? 'selected' : '' ?>>
                  <?= e((string) $w['name']) ?><?= ((int) ($w['is_active'] ?? 0) === 1) ? '' : ' (Nonaktif)' ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label class="form-label">Status</label>
            <?php $st = (string) ($editSchedule['status'] ?? 'planned'); ?>
            <select class="form-select" name="status">
              <option value="planned" <?= $st === 'planned' ? 'selected' : '' ?>>Planned</option>
              <option value="completed" <?= $st === 'completed' ? 'selected' : '' ?>>Completed</option>
            </select>
          </div>

          <div>
            <label class="form-label">Catatan (opsional)</label>
            <textarea class="form-control" name="notes" rows="3" maxlength="1000" placeholder="Catatan akses / instruksi khusus"><?= e((string) ($editSchedule['notes'] ?? '')) ?></textarea>
          </div>

          <div class="d-flex gap-2">
            <button class="btn btn-primary" type="submit"><i class="bi bi-save me-1"></i> <?= $isEdit ? 'Simpan Perubahan' : 'Tambah Jadwal' ?></button>
            <?php if ($isEdit): ?>
              <a class="btn btn-outline-secondary" href="schedules.php">Batal</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-7">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Daftar Jadwal</div>
        <div class="small-muted">Klik tombol edit untuk mengubah data.</div>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0 align-middle">
            <thead>
              <tr>
                <th>Jadwal</th>
                <th style="width:180px;">Waktu</th>
                <th style="width:160px;">Petugas</th>
                <th style="width:110px;">Status</th>
                <th style="width:90px;"></th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($schedules)): ?>
                <tr><td colspan="5" class="text-center py-4 small-muted">Belum ada jadwal.</td></tr>
              <?php else: ?>
                <?php foreach ($schedules as $s): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e((string) $s['title']) ?></div>
                      <div class="small-muted"><?= e((string) ($s['area'] ?? '')) ?></div>
                      <?php if (!empty($s['notes'])): ?>
                        <div class="small text-muted mt-1"><?= e((string) $s['notes']) ?></div>
                      <?php endif; ?>
                    </td>
                    <td class="text-muted">
                      <div><?= e((string) $s['pickup_date']) ?></div>
                      <div class="small-muted"><?= e((string) $s['pickup_time']) ?></div>
                    </td>
                    <td><div><?= e((string) ($s['worker_name'] ?? '(Belum ditentukan)')) ?></div></td>
                    <td>
                      <?php if (($s['status'] ?? '') === 'completed'): ?>
                        <span class="badge bg-success">Completed</span>
                      <?php else: ?>
                        <span class="badge text-bg-secondary">Planned</span>
                      <?php endif; ?>
                    </td>
                    <td class="text-end">
                      <a class="btn btn-sm btn-outline-primary" href="schedules.php?edit=<?= e((string) $s['id']) ?>">Edit</a>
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
