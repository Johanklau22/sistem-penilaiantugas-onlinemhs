<?php
require_once 'includes/auth.php';
requireLogin();
require_once 'config/database.php';

$pageTitle = 'Dashboard Tugas';
$user = currentUser();
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
$activePanel = $_GET['panel'] ?? 'recent';

function formatHariIndonesia(string $dateTime): string
{
    $hari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu',
    ];

    return $hari[date('l', strtotime($dateTime))] ?? date('l', strtotime($dateTime));
}

function formatTanggalIndonesia(string $dateTime): string
{
    $bulan = [
        1 => 'Januari',
        2 => 'Februari',
        3 => 'Maret',
        4 => 'April',
        5 => 'Mei',
        6 => 'Juni',
        7 => 'Juli',
        8 => 'Agustus',
        9 => 'September',
        10 => 'Oktober',
        11 => 'November',
        12 => 'Desember',
    ];

    $timestamp = strtotime($dateTime);
    return date('d', $timestamp) . ' ' . $bulan[(int) date('n', $timestamp)] . ' ' . date('Y', $timestamp);
}

if (isDosen() && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'grade_submission';

    if ($action === 'add_task') {
        $judul = trim($_POST['judul'] ?? '');
        $deskripsi = trim($_POST['deskripsi'] ?? '');
        $deadline = $_POST['deadline'] ?? '';

        if ($judul === '' || $deskripsi === '' || $deadline === '') {
            header('Location: dashboard.php?error=Judul, keterangan, dan deadline tugas wajib diisi');
            exit;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO tasks (dosen_id, judul, deskripsi, deadline) VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$user['id'], $judul, $deskripsi, $deadline]);

        header('Location: dashboard.php?success=Tugas baru telah di tambahkan');
        exit;
    }

    if ($action === 'grade_submission' || $action === 'edit_grade') {
        $submissionId = (int) ($_POST['submission_id'] ?? 0);
        $nilai = (int) ($_POST['nilai'] ?? 0);
        $catatan = trim($_POST['catatan'] ?? '');

        if ($submissionId <= 0 || $nilai < 0 || $nilai > 100) {
            header('Location: dashboard.php?panel=grading&error=' . rawurlencode('Nilai harus berada di antara 0 sampai 100'));
            exit;
        }

        $check = $pdo->prepare(
            'SELECT submissions.nilai
             FROM submissions
             JOIN tasks ON tasks.id = submissions.task_id
             WHERE submissions.id = ? AND tasks.dosen_id = ?'
        );
        $check->execute([$submissionId, $user['id']]);
        $currentSubmission = $check->fetch();

        if (!$currentSubmission) {
            header('Location: dashboard.php?panel=grading&error=' . rawurlencode('Data pengumpulan tidak ditemukan'));
            exit;
        }

        if ($action === 'grade_submission' && $currentSubmission['nilai'] !== null) {
            header('Location: dashboard.php?panel=grading&error=' . rawurlencode('Gunakan tombol Edit untuk mengubah nilai'));
            exit;
        }

        $stmt = $pdo->prepare(
            'UPDATE submissions SET nilai = ?, catatan = ?, dinilai_oleh = ?, dinilai_pada = NOW() WHERE id = ?'
        );
        $stmt->execute([$nilai, $catatan, $user['id'], $submissionId]);

        $message = $action === 'edit_grade' ? 'Data Berhasil Diedit' : 'Nilai berhasil disimpan';
        header('Location: dashboard.php?panel=grading&success=' . rawurlencode($message));
        exit;
    }
}

if (isDosen()) {
    $stmt = $pdo->prepare(
        'SELECT tasks.*, users.nama_lengkap AS nama_dosen
         FROM tasks
         JOIN users ON users.id = tasks.dosen_id
         WHERE tasks.dosen_id = ?
         ORDER BY tasks.deadline ASC'
    );
    $stmt->execute([$user['id']]);
    $tasks = $stmt->fetchAll();
} else {
    $tasks = $pdo->query(
        'SELECT tasks.*, users.nama_lengkap AS nama_dosen
         FROM tasks
         JOIN users ON users.id = tasks.dosen_id
         ORDER BY tasks.deadline ASC'
    )->fetchAll();
}

$submissions = [];
if (isMahasiswa()) {
    $stmt = $pdo->prepare(
        'SELECT submissions.*, tasks.judul
         FROM submissions
         JOIN tasks ON tasks.id = submissions.task_id
         WHERE submissions.mahasiswa_id = ?
         ORDER BY submissions.diupload_pada DESC'
    );
    $stmt->execute([$user['id']]);

    foreach ($stmt->fetchAll() as $submission) {
        if (!isset($submissions[$submission['task_id']])) {
            $submissions[$submission['task_id']] = $submission;
        }
    }
}

if (isDosen()) {
    $stmt = $pdo->prepare(
        'SELECT submissions.*, tasks.judul, tasks.deadline, users.nama_lengkap AS nama_mahasiswa, users.nim AS nim_mahasiswa
         FROM submissions
         JOIN tasks ON tasks.id = submissions.task_id
         JOIN users ON users.id = submissions.mahasiswa_id
         WHERE tasks.dosen_id = ?
         ORDER BY submissions.diupload_pada DESC'
    );
    $stmt->execute([$user['id']]);
    $submissions = $stmt->fetchAll();
}

include 'includes/header.php';
include 'includes/navbar.php';
?>

<main class="app-shell">
    <section class="dashboard-head <?= isDosen() ? 'dosen-head' : '' ?>">
        <div>
            <p class="eyebrow"><?= isDosen() ? 'Dashboard Dosen' : 'Dashboard Mahasiswa' ?></p>
            <h1 class="<?= isDosen() ? 'dosen-title' : 'mahasiswa-title' ?>"><?= isDosen() ? 'Pengumpulan Tugas Mahasiswa' : 'Kumpulkan Tugas' ?></h1>

        </div>
        <?php if (isMahasiswa()): ?>
            <a class="btn btn-primary" href="upload.php">Upload Tugas</a>
        <?php else: ?>
            <div class="dashboard-actions dashboard-actions-raised">
                <button class="btn btn-primary panel-btn" type="button" onclick="showDosenPanel('task-form-panel', this)">Tambah Tugas Baru</button>
                <button class="btn btn-ghost panel-btn" type="button" onclick="showDosenPanel('grading-panel', this)">Penilaian Tugas</button>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if (isDosen()): ?>
        <section class="section-panel dosen-panel recent-submission-panel" id="recent-submission-panel" <?= $activePanel === 'grading' ? 'hidden' : '' ?>>
            <div class="section-title">
                <h2>Mahasiswa Baru Mengumpulkan Tugas</h2>
                <span><?= count($submissions) ?> pengumpulan terbaru</span>
            </div>

            <div class="table-wrap">
                <table class="recent-table">
                    <thead>
                        <tr>
                            <th>Mahasiswa</th>
                            <th>NIM</th>
                            <th>Tugas</th>
                            <th>Hari</th>
                            <th>Tanggal</th>
                            <th>Waktu</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submissions as $submission): ?>
                            <?php $isLate = date('Y-m-d', strtotime($submission['diupload_pada'])) > $submission['deadline']; ?>
                            <tr>
                                <td><?= htmlspecialchars($submission['nama_mahasiswa']) ?></td>
                                <td><?= htmlspecialchars($submission['nim_mahasiswa'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($submission['judul']) ?></td>
                                <td><?= formatHariIndonesia($submission['diupload_pada']) ?></td>
                                <td><?= formatTanggalIndonesia($submission['diupload_pada']) ?></td>
                                <td><?= date('H:i', strtotime($submission['diupload_pada'])) ?> WIB</td>
                                <td>
                                    <?php if ($isLate): ?>
                                        <span class="deadline-badge deadline-late">Tidak tepat waktu</span>
                                    <?php else: ?>
                                        <span class="deadline-badge deadline-ok">Tepat waktu</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (count($submissions) === 0): ?>
                            <tr>
                                <td colspan="7" class="empty-state">Belum ada mahasiswa yang mengumpulkan tugas.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="section-panel task-form-panel dosen-panel" id="task-form-panel" hidden>
            <div class="section-title">
                <h2>Tambah Tugas Baru</h2>
                <span>Isi detail tugas untuk mahasiswa</span>
            </div>
            <form class="task-form" method="POST" action="dashboard.php">
                <input type="hidden" name="action" value="add_task">

                <label for="judul">Judul Tugas</label>
                <input type="text" id="judul" name="judul" placeholder="Contoh: Makalah Sistem Informasi" required>

                <label for="deskripsi">Keterangan Tugas</label>
                <textarea id="deskripsi" name="deskripsi" rows="4" placeholder="Tuliskan instruksi atau keterangan tugas" required></textarea>

                <label for="deadline">Deadline</label>
                <input type="date" id="deadline" name="deadline" required>

                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Simpan Tugas</button>
                    <button class="btn btn-ghost" type="button" onclick="showDosenPanel('recent-submission-panel')">Batal</button>
                </div>
            </form>
        </section>

        <section class="section-panel dosen-panel" id="grading-panel" <?= $activePanel === 'grading' ? '' : 'hidden' ?>>
            <div class="section-title">
                <h2>Penilaian Tugas</h2>
                <span><?= count($submissions) ?> pengumpulan</span>
            </div>

            <div class="table-wrap">
                <table class="grading-table">
                    <thead>
                        <tr>
                            <th>Mahasiswa</th>
                            <th>NIM</th>
                            <th>Tugas</th>
                            <th>File</th>
                            <th>Status Deadline</th>
                            <th>Nilai</th>
                            <th>Form Input Nilai</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($submissions as $submission): ?>
                            <?php $isLate = date('Y-m-d', strtotime($submission['diupload_pada'])) > $submission['deadline']; ?>
                            <?php $hasGrade = $submission['nilai'] !== null; ?>
                            <tr>
                                <td><?= htmlspecialchars($submission['nama_mahasiswa']) ?></td>
                                <td><?= htmlspecialchars($submission['nim_mahasiswa'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($submission['judul']) ?></td>
                                <td><a href="<?= htmlspecialchars($submission['file_path']) ?>" target="_blank">Lihat File</a></td>
                                <td>
                                    <?php if ($isLate): ?>
                                        <span class="deadline-badge deadline-late">Deadline sudah lewat</span>
                                    <?php else: ?>
                                        <span class="deadline-badge deadline-ok">Tepat waktu</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $hasGrade ? htmlspecialchars($submission['nilai']) : 'Belum dinilai' ?></td>
                                <td>
                                    <form class="grade-form" method="POST" action="dashboard.php">
                                        <input type="hidden" name="submission_id" value="<?= $submission['id'] ?>">
                                        <input type="number" name="nilai" min="0" max="100" placeholder="0-100" value="<?= htmlspecialchars($submission['nilai'] ?? '') ?>" required>
                                        <input type="text" name="catatan" placeholder="Catatan" value="<?= htmlspecialchars($submission['catatan'] ?? '') ?>">
                                        <button class="btn btn-primary btn-small" type="submit" name="action" value="grade_submission" <?= $hasGrade ? 'disabled' : '' ?>>Simpan</button>
                                        <button class="btn btn-warning btn-small" type="submit" name="action" value="edit_grade" <?= $hasGrade ? '' : 'disabled' ?>>Edit</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (count($submissions) === 0): ?>
                            <tr>
                                <td colspan="7" class="empty-state">Belum ada tugas yang dikumpulkan mahasiswa.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if (isMahasiswa()): ?>
        <section class="section-panel">
            <div class="section-title">
                <h2>Daftar Tugas</h2>
                <span><?= count($tasks) ?> tugas tersedia</span>
            </div>

            <div class="task-grid">
                <?php foreach ($tasks as $task): ?>
                    <?php $studentSubmission = $submissions[$task['id']] ?? null; ?>
                    <article class="task-card">
                        <div class="task-topline">
                            <span class="badge">Tugas</span>
                            <time><?= date('d M Y', strtotime($task['deadline'])) ?></time>
                        </div>
                        <h3><?= htmlspecialchars($task['judul']) ?></h3>
                        <p><?= htmlspecialchars($task['deskripsi']) ?></p>
                        <div class="task-meta">
                            <span>Dosen: <?= htmlspecialchars($task['nama_dosen']) ?></span>
                            <?php if ($studentSubmission): ?>
                                <span class="btn btn-done">Sudah diUpload</span>
                            <?php else: ?>
                                <a href="upload.php?task_id=<?= $task['id'] ?>" class="btn btn-secondary">Upload Tugas</a>
                            <?php endif; ?>
                        </div>
                        <?php if ($studentSubmission && $studentSubmission['nilai'] !== null): ?>
                            <button class="btn btn-ghost btn-full toggle-grade" type="button" data-target="nilai-<?= $studentSubmission['id'] ?>" onclick="toggleNilai(this)">
                                Lihat Nilai
                            </button>
                            <div class="grade-preview" id="nilai-<?= $studentSubmission['id'] ?>" hidden>
                                <div>
                                    <span>Status</span>
                                    <strong>Sudah dinilai</strong>
                                </div>
                                <div>
                                    <span>Nilai</span>
                                    <strong><?= htmlspecialchars($studentSubmission['nilai']) ?></strong>
                                </div>
                                <div>
                                    <span>Catatan Dosen</span>
                                    <strong><?= $studentSubmission['catatan'] ? htmlspecialchars($studentSubmission['catatan']) : '-' ?></strong>
                                </div>
                            </div>
                        <?php elseif ($studentSubmission): ?>
                            <div class="grade-preview">
                                <div>
                                    <span>Status</span>
                                    <strong>Belum dinilai</strong>
                                </div>
                            </div>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</main>

<?php include 'includes/footer.php'; ?>