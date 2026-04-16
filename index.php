<?php

declare(strict_types=1);

require __DIR__ . '/app.php';

$dbError = '';
$stats = [
    'reports' => 0,
    'upcoming_schedules' => 0,
    'active_workers' => 0,
];
$recentReports = [];
$recentSchedules = [];

try {
    $pdo = db();

    $stats['reports'] = (int) $pdo->query('SELECT COUNT(*) FROM reports')->fetchColumn();
    $stats['upcoming_schedules'] = (int) $pdo->query('SELECT COUNT(*) FROM schedules WHERE pickup_date >= CURDATE()')->fetchColumn();
    $stats['active_workers'] = (int) $pdo->query('SELECT COUNT(*) FROM workers WHERE is_active = 1')->fetchColumn();

    $recentReports = $pdo->query('SELECT id, title, description, created_at FROM reports ORDER BY id DESC LIMIT 5')->fetchAll();
    $recentSchedules = $pdo->query('SELECT id, title, area, pickup_date, pickup_time, status FROM schedules ORDER BY pickup_date DESC, pickup_time DESC, id DESC LIMIT 5')->fetchAll();
} catch (Throwable $e) {
    $dbError = env('APP_ENV', 'production') === 'local'
        ? ('DB error: ' . $e->getMessage())
        : 'Database belum siap / konfigurasi belum benar.';
}

render_header('Dashboard', 'dashboard');
?>

<?php if ($dbError !== ''): ?>
  <div class="alert alert-warning border" role="alert"><?= e($dbError) ?></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-12 col-md-4">
    <div class="card">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between">
          <div>
            <div class="small-muted">Total Laporan</div>
            <div class="h3 mb-0"><?= e((string) $stats['reports']) ?></div>
          </div>
          <div class="bg-primary-subtle text-primary rounded-3 d-inline-flex align-items-center justify-content-center" style="width:44px;height:44px;">
            <i class="bi bi-flag"></i>
          </div>
        </div>
        <div class="mt-3">
          <a class="btn btn-sm btn-primary" href="reports.php">Buat laporan</a>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="card">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between">
          <div>
            <div class="small-muted">Jadwal Mendatang</div>
            <div class="h3 mb-0"><?= e((string) $stats['upcoming_schedules']) ?></div>
          </div>
          <div class="bg-info-subtle text-info rounded-3 d-inline-flex align-items-center justify-content-center" style="width:44px;height:44px;">
            <i class="bi bi-calendar2-week"></i>
          </div>
        </div>
        <div class="mt-3">
          <a class="btn btn-sm btn-outline-primary" href="schedules.php">Kelola jadwal</a>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="card">
      <div class="card-body">
        <div class="d-flex align-items-center justify-content-between">
          <div>
            <div class="small-muted">Petugas Aktif</div>
            <div class="h3 mb-0"><?= e((string) $stats['active_workers']) ?></div>
          </div>
          <div class="bg-success-subtle text-success rounded-3 d-inline-flex align-items-center justify-content-center" style="width:44px;height:44px;">
            <i class="bi bi-people"></i>
          </div>
        </div>
        <div class="mt-3">
          <a class="btn btn-sm btn-outline-primary" href="workers.php">Monitoring</a>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mt-1">
  <div class="col-12 col-lg-6">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Laporan Terbaru</div>
        <div class="small-muted">Ringkasan 5 laporan terakhir.</div>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0 align-middle">
            <thead>
              <tr>
                <th style="width:80px;">ID</th>
                <th>Judul</th>
                <th style="width:140px;">Waktu</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recentReports)): ?>
                <tr><td colspan="3" class="text-center py-4 small-muted">Belum ada laporan.</td></tr>
              <?php else: ?>
                <?php foreach ($recentReports as $r): ?>
                  <tr>
                    <td class="text-muted">#<?= e((string) $r['id']) ?></td>
                    <td>
                      <div class="fw-semibold"><?= e((string) $r['title']) ?></div>
                      <div class="small-muted text-truncate" style="max-width:360px;">
                        <?= e((string) $r['description']) ?>
                      </div>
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

  <div class="col-12 col-lg-6">
    <div class="card">
      <div class="card-header bg-white border-bottom">
        <div class="fw-semibold">Jadwal Terbaru</div>
        <div class="small-muted">Ringkasan 5 jadwal terakhir.</div>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table mb-0 align-middle">
            <thead>
              <tr>
                <th>Judul</th>
                <th style="width:150px;">Tanggal</th>
                <th style="width:110px;">Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recentSchedules)): ?>
                <tr><td colspan="3" class="text-center py-4 small-muted">Belum ada jadwal.</td></tr>
              <?php else: ?>
                <?php foreach ($recentSchedules as $s): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold"><?= e((string) $s['title']) ?></div>
                      <div class="small-muted"><?= e((string) ($s['area'] ?? '')) ?></div>
                    </td>
                    <td class="text-muted">
                      <div><?= e((string) $s['pickup_date']) ?></div>
                      <div class="small-muted"><?= e((string) $s['pickup_time']) ?></div>
                    </td>
                    <td>
                      <?php if (($s['status'] ?? '') === 'completed'): ?>
                        <span class="badge bg-success">Completed</span>
                      <?php else: ?>
                        <span class="badge text-bg-secondary">Planned</span>
                      <?php endif; ?>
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
