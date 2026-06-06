<?php
/**
 * Dashboard Mitra (Partner Dashboard)
 * Pilah-Pilih Partner Dashboard System
 * * Features:
 * - Quick stats (shipment count, total weight, last pickup status)
 * - Real-time shipment progress timeline
 * - Environmental impact calculator
 * - Quick action buttons
 * - Shipment history table
 */

require_once 'config.php';
require_login();  // Redirect to login if not authenticated

$user_id = $_SESSION['user_id'];
$company_name = $_SESSION['company_name'] ?? '';

try {
    // Get user information
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch();

    // Get total shipments
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM shipments WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $total_shipments = $stmt->fetch()['total'];

    // Get total weight
    $stmt = $pdo->prepare("
        SELECT 
            SUM(COALESCE(actual_weight, estimated_weight)) as total_weight 
        FROM shipments 
        WHERE user_id = ? AND status IN ('picked_up', 'processed', 'finished')
    ");
    $stmt->execute([$user_id]);
    $total_weight = $stmt->fetch()['total_weight'] ?? 0;

    // Get last pickup status
    $stmt = $pdo->prepare("
        SELECT status, pickup_date, created_at 
        FROM shipments 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$user_id]);
    $last_pickup = $stmt->fetch();

    // Get impact data
    $stmt = $pdo->prepare("SELECT * FROM impact_data WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $impact = $stmt->fetch();

    // Get latest shipment for timeline
    $stmt = $pdo->prepare("
        SELECT * FROM shipments 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 1
    ");
    $stmt->execute([$user_id]);
    $latest_shipment = $stmt->fetch();

    // Get recent shipments for history table (limit 10)
    $stmt = $pdo->prepare("
        SELECT * FROM shipments 
        WHERE user_id = ? 
        ORDER BY created_at DESC 
        LIMIT 10
    ");
    $stmt->execute([$user_id]);
    $shipments = $stmt->fetchAll();

    // Calculate conversion rates (based on industry standards)
    $carbon_per_kg = 0.5;  // kg CO2 per kg waste
    $compost_conversion = 0.35;  // 35% of waste becomes compost
    $carbon_reduced = $total_weight * $carbon_per_kg;
    $compost_generated = $total_weight * $compost_conversion;

    // Update impact data (recalculate)
    if ($impact) {
        $stmt = $pdo->prepare("
            UPDATE impact_data 
            SET total_waste_kg = ?, carbon_reduced_kg = ?, compost_generated_kg = ? 
            WHERE user_id = ?
        ");
        $stmt->execute([$total_weight, $carbon_reduced, $compost_generated, $user_id]);
    }

    log_audit_action($user_id, 'DASHBOARD_VIEW', 'Accessed dashboard', $pdo);

} catch (PDOException $e) {
    error_log("Dashboard error: " . $e->getMessage());
    die("Error loading dashboard data");
}

// Status badge helper
function get_status_badge($status) {
    $badges = [
        'waiting' => ['bg-warning', 'Menunggu', 'bi-hourglass-split'],
        'picked_up' => ['bg-info', 'Dijemput', 'bi-truck'],
        'processed' => ['bg-primary', 'Diproses', 'bi-gear'],
        'finished' => ['bg-success', 'Selesai', 'bi-check-circle'],
        'cancelled' => ['bg-danger', 'Dibatalkan', 'bi-x-circle']
    ];
    
    if (isset($badges[$status])) {
        return $badges[$status];
    }
    return ['bg-secondary', 'Unknown', 'bi-question-circle'];
}

// Get status progress (0-100%)
function get_status_progress($status) {
    $progress = [
        'waiting' => 20,
        'picked_up' => 40,
        'processed' => 70,
        'finished' => 100,
        'cancelled' => 0
    ];
    return $progress[$status] ?? 0;
}

?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Mitra - pilah-pilih.</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,200..800&family=Inter:wght@300;400;500;600;700&family=Playfair+Display:ital,wght@0,400..800;1,400..800&family=Share+Tech&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link href="dashboard.css" rel="stylesheet">
</head>
<body>
    <nav class="dashboard-navbar">
        <div class="container-fluid">
            <a class="navbar-brand text-decoration-none" href="#">
                <span class="navbar-brand-text">pilah-pilih.</span>
            </a>
            <div class="navbar-user">
                <span class="user-name"><i class="bi bi-person-circle"></i> <?php echo htmlspecialchars($company_name); ?></span>
                <a href="logout.php" class="btn-logout"><i class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </div>
    </nav>

    <?php if (isset($_GET['welcome'])): ?>
    <div class="welcome-banner">
        <div class="container-fluid">
            <i class="bi bi-check-circle-fill"></i>
            <div>
                <h4>Selamat Datang di Dashboard Mitra!</h4>
                <p>Kelola pengangkutan sampah organik Anda dengan mudah dan efisien.</p>
            </div>
            <button class="btn-close-banner" onclick="this.parentElement.parentElement.style.opacity='0'; setTimeout(() => this.parentElement.parentElement.style.display='none', 500);">
                <i class="bi bi-x"></i>
            </button>
        </div>
    </div>
    <?php endif; ?>

    <div class="dashboard-container">
        <div class="container-fluid">
            
            <div class="row">
                <h5 class="section-title"><i class="bi bi-lightning-charge-fill"></i> Aksi Cepat</h5>
                <div class="col-12">
                    <div class="action-buttons">
                        <a href="form_jemput.php" class="action-btn action-btn-primary">
                            <i class="bi bi-calendar-plus"></i>
                            <span>
                                <strong>Jadwalkan Jemput</strong>
                                <small>Buat permintaan pengangkutan baru</small>
                            </span>
                        </a>
                        <a href="https://wa.me/628123456789?text=Halo%20Pilah-Pilih%2C%20saya%20ingin%20konsultasi" target="_blank" class="action-btn action-btn-secondary">
                            <i class="bi bi-whatsapp"></i>
                            <span>
                                <strong>Hubungi Admin</strong>
                                <small>Chat via WhatsApp</small>
                            </span>
                        </a>
                        <a href="#history" class="action-btn action-btn-tertiary">
                            <i class="bi bi-file-text"></i>
                            <span>
                                <strong>Lihat Riwayat</strong>
                                <small>Laporan lengkap pengiriman</small>
                            </span>
                        </a>
                    </div>
                </div>
            </div>

            <div class="row">
                <h5 class="section-title"><i class="bi bi-speedometer2"></i> Statistik Cepat</h5>

                <div class="col-md-4 mb-3">
                    <div class="stat-card stat-card-1">
                        <div class="stat-icon">
                            <i class="bi bi-truck"></i>
                        </div>
                        <div class="stat-content">
                            <h6>Total Pengiriman</h6>
                            <p class="stat-number"><?php echo $total_shipments; ?></p>
                            <small class="stat-label">Pengiriman sampah organik</small>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="stat-card stat-card-2">
                        <div class="stat-icon">
                            <i class="bi bi-box-seam"></i>
                        </div>
                        <div class="stat-content">
                            <h6>Total Berat</h6>
                            <p class="stat-number"><?php echo number_format($total_weight, 1); ?> <span class="unit">kg</span></p>
                            <small class="stat-label">Sampah yang telah diangkut</small>
                        </div>
                    </div>
                </div>

                <div class="col-md-4 mb-3">
                    <div class="stat-card stat-card-3">
                        <div class="stat-icon">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <div class="stat-content">
                            <h6>Status Terakhir</h6>
                            <?php if ($last_pickup): 
                                $badge = get_status_badge($last_pickup['status']);
                            ?>
                                <p class="stat-number" style="font-size: 1.1rem; margin-top: 5px;">
                                    <span class="status-badge bg-<?php echo substr($badge[0], 3); ?>">
                                        <i class="bi <?php echo $badge[2]; ?>"></i> <?php echo $badge[1]; ?>
                                    </span>
                                </p>
                                <small class="stat-label"><?php echo date('d M Y', strtotime($last_pickup['created_at'])); ?></small>
                            <?php else: ?>
                                <p class="stat-number" style="font-size: 0.9rem; color: #999; margin-top: 10px;">Belum ada pengiriman</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <?php if ($latest_shipment): ?>
            <div class="row">
                <div class="col-12">
                    <h5 class="section-title"><i class="bi bi-diagram-3"></i> Status Pengiriman Terbaru</h5>
                    
                    <div class="timeline-card">
                        <div class="timeline-header">
                            <h6>Pengiriman #<?php echo str_pad($latest_shipment['id'], 5, '0', STR_PAD_LEFT); ?></h6>
                            <span class="timeline-date"><?php echo date('d M Y', strtotime($latest_shipment['created_at'])); ?></span>
                        </div>

                        <div class="progress-bar-container">
                            <div class="progress-bar-background">
                                <div class="progress-bar-fill" style="width: <?php echo get_status_progress($latest_shipment['status']); ?>%;"></div>
                            </div>
                        </div>

                        <div class="timeline-steps">
                            <div class="step <?php echo get_status_progress($latest_shipment['status']) >= 20 ? 'active' : ''; ?>">
                                <div class="step-circle">1</div>
                                <p class="step-label">Menunggu</p>
                            </div>
                            <div class="step <?php echo get_status_progress($latest_shipment['status']) >= 40 ? 'active' : ''; ?>">
                                <div class="step-circle">2</div>
                                <p class="step-label">Dijemput</p>
                            </div>
                            <div class="step <?php echo get_status_progress($latest_shipment['status']) >= 70 ? 'active' : ''; ?>">
                                <div class="step-circle">3</div>
                                <p class="step-label">Diproses</p>
                            </div>
                            <div class="step <?php echo get_status_progress($latest_shipment['status']) >= 100 ? 'active' : ''; ?>">
                                <div class="step-circle">4</div>
                                <p class="step-label">Selesai</p>
                            </div>
                        </div>

                        <div class="timeline-details">
                            <div class="detail-item">
                                <strong>Jenis Sampah:</strong> <?php echo htmlspecialchars($latest_shipment['waste_type']); ?>
                            </div>
                            <div class="detail-item">
                                <strong>Berat Estimasi:</strong> <?php echo $latest_shipment['estimated_weight']; ?> kg
                                <?php if ($latest_shipment['actual_weight']): ?>
                                    <br><strong>Berat Aktual:</strong> <?php echo $latest_shipment['actual_weight']; ?> kg
                                <?php endif; ?>
                            </div>
                            <div class="detail-item">
                                <strong>Tanggal Jemput:</strong> <?php echo date('d M Y H:i', strtotime($latest_shipment['pickup_date'])); ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <div class="row">
                <h5 class="section-title"><i class="bi bi-graph-up-arrow"></i> Dampak Lingkungan</h5>

                <div class="col-md-6 mb-3">
                    <div class="impact-card impact-card-carbon">
                        <div class="impact-icon">
                            <i class="bi bi-cloud-fill"></i>
                        </div>
                        <div class="impact-content">
                            <h6>Pengurangan Karbon</h6>
                            <p class="impact-number"><?php echo number_format($carbon_reduced, 2); ?></p>
                            <p class="impact-unit">kg CO₂ terhindar</p>
                            <small class="impact-info">Setara dengan menanam <?php echo floor($carbon_reduced / 20); ?> pohon</small>
                        </div>
                    </div>
                </div>

                <div class="col-md-6 mb-3">
                    <div class="impact-card impact-card-compost">
                        <div class="impact-icon">
                            <i class="bi bi-leaves"></i>
                        </div>
                        <div class="impact-content">
                            <h6>Kompos Dihasilkan</h6>
                            <p class="impact-number"><?php echo number_format($compost_generated, 2); ?></p>
                            <p class="impact-unit">kg kompos berkualitas</p>
                            <small class="impact-info">Dapat digunakan untuk pertanian berkelanjutan</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    <h5 class="section-title" id="history"><i class="bi bi-clock-history"></i> Riwayat Pengiriman</h5>

                    <div class="table-responsive">
                        <table class="history-table">
                            <thead>
                                <tr>
                                    <th>ID Pengiriman</th>
                                    <th>Tanggal</th>
                                    <th>Jenis Sampah</th>
                                    <th>Berat (kg)</th>
                                    <th>Status</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (count($shipments) > 0): ?>
                                    <?php foreach ($shipments as $shipment): 
                                        $badge = get_status_badge($shipment['status']);
                                    ?>
                                    <tr class="history-row">
                                        <td data-label="ID Pengiriman">
                                            <strong>#<?php echo str_pad($shipment['id'], 5, '0', STR_PAD_LEFT); ?></strong>
                                        </td>
                                        <td data-label="Tanggal"><?php echo date('d M Y', strtotime($shipment['created_at'])); ?></td>
                                        <td data-label="Jenis Sampah"><?php echo htmlspecialchars($shipment['waste_type']); ?></td>
                                        <td data-label="Berat"><?php echo $shipment['actual_weight'] ?? $shipment['estimated_weight']; ?></td>
                                        <td data-label="Status">
                                            <span class="status-badge bg-<?php echo substr($badge[0], 3); ?>">
                                                <i class="bi <?php echo $badge[2]; ?>"></i> <?php echo $badge[1]; ?>
                                            </span>
                                        </td>
                                        <td data-label="Aksi">
                                            <button class="btn-detail" data-shipment-id="<?php echo $shipment['id']; ?>">
                                                <i class="bi bi-eye"></i> Detail
                                            </button>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" class="text-center" style="padding: 30px;">
                                            <p style="color: #999; margin: 0; font-family: 'Inter', sans-serif;">Belum ada riwayat pengiriman</p>
                                            <a href="form_jemput.php" style="color: #2D5A27; font-weight: 600; text-decoration: none; font-family: 'Inter', sans-serif;">
                                                Buat pengiriman pertama Anda &rarr;
                                            </a>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <footer class="dashboard-footer">
        <p>&copy; 2026 Pilah-Pilih. Logistik Sampah Organik. Semua Hak Dilindungi.</p>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Detail button handler
        document.querySelectorAll('.btn-detail').forEach(btn => {
            btn.addEventListener('click', function() {
                const shipmentId = this.getAttribute('data-shipment-id');
                // You can create a modal or detail page for this
                alert('Detail Pengiriman #' + shipmentId.padStart(5, '0'));
            });
        });

        // Auto-hide welcome banner after 5 seconds
        setTimeout(() => {
            const banner = document.querySelector('.welcome-banner');
            if (banner && !banner.style.display) {
                banner.style.opacity = '0';
                setTimeout(() => banner.style.display = 'none', 500);
            }
        }, 5000);
    </script>
</body>
</html>