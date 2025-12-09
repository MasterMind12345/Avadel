<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit();
}

$pdo = getDBConnection();

$limit = 20;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$where_clause = '';
$params = [];

if (!empty($search)) {
    $where_clause = "WHERE (matricule LIKE ? OR full_name LIKE ? OR email LIKE ?)";
    $search_term = "%$search%";
    $params = array_fill(0, 3, $search_term);
}

$count_stmt = $pdo->prepare("SELECT COUNT(*) FROM voters $where_clause");
$count_stmt->execute($params);
$total_voters = $count_stmt->fetchColumn();
$total_pages = ceil($total_voters / $limit);

$stmt = $pdo->prepare("
    SELECT *, 
           CASE 
               WHEN has_voted = 1 THEN 'A voté'
               WHEN device_fingerprint IS NOT NULL THEN 'Inscrit'
               ELSE 'Non inscrit'
           END as status
    FROM voters 
    $where_clause 
    ORDER BY created_at DESC 
    LIMIT ? OFFSET ?
");
$all_params = array_merge($params, [$limit, $offset]);
$stmt->execute($all_params);
$voters = $stmt->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['csv_file'])) {
    $file = $_FILES['csv_file'];
    
    if ($file['error'] === UPLOAD_ERR_OK) {
        $handle = fopen($file['tmp_name'], 'r');
        $imported = 0;
        $errors = [];
        
        while (($data = fgetcsv($handle, 1000, ',')) !== FALSE) {
            if (count($data) >= 2) {
                $matricule = trim($data[0]);
                $full_name = trim($data[1]);
                $email = isset($data[2]) ? trim($data[2]) : null;
                $faculty = isset($data[3]) ? trim($data[3]) : null;
                
                if (!empty($matricule) && !empty($full_name)) {
                    try {
                        $stmt = $pdo->prepare("
                            INSERT INTO voters (matricule, full_name, email, faculty, created_at)
                            VALUES (?, ?, ?, ?, NOW())
                            ON DUPLICATE KEY UPDATE 
                                full_name = VALUES(full_name),
                                email = VALUES(email),
                                faculty = VALUES(faculty)
                        ");
                        $stmt->execute([$matricule, $full_name, $email, $faculty]);
                        $imported++;
                    } catch (PDOException $e) {
                        $errors[] = "Erreur pour $matricule: " . $e->getMessage();
                    }
                }
            }
        }
        fclose($handle);
        
        $import_message = "$imported votants importés avec succès.";
        if (!empty($errors)) {
            $import_message .= " Erreurs: " . implode(', ', $errors);
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avadel Admin - Gestion des Votants</title>
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body>
    <?php include 'includes/header.php'; ?>
    
    <div class="admin-container">
        <?php include 'includes/sidebar.php'; ?>
        
        <main class="admin-main">
            <h1>Gestion des Votants</h1>
            
            <div class="admin-actions">
                <form method="GET" class="search-form">
                    <input type="text" name="search" placeholder="Rechercher par matricule ou nom..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary">Rechercher</button>
                    <?php if (!empty($search)): ?>
                        <a href="voters.php" class="btn btn-secondary">Effacer</a>
                    <?php endif; ?>
                </form>
                
                <div class="import-section">
                    <h3>Importer des votants (CSV)</h3>
                    <form method="POST" enctype="multipart/form-data">
                        <input type="file" name="csv_file" accept=".csv" required>
                        <button type="submit" class="btn btn-success">Importer CSV</button>
                        <small>Format: matricule,nom_complet,email,faculté</small>
                    </form>
                    <?php if (isset($import_message)): ?>
                        <div class="alert alert-info"><?php echo $import_message; ?></div>
                    <?php endif; ?>
                </div>
                
                <button onclick="exportToCSV()" class="btn btn-export">Exporter en CSV</button>
                <a href="add_voter.php" class="btn btn-primary">Ajouter un votant</a>
            </div>
            
            <div class="stats-cards">
                <div class="stat-card">
                    <h3>Total Votants</h3>
                    <p class="stat-number"><?php echo $total_voters; ?></p>
                </div>
                <div class="stat-card">
                    <h3>A voté</h3>
                    <?php 
                    $stmt = $pdo->query("SELECT COUNT(*) FROM voters WHERE has_voted = 1");
                    $voted = $stmt->fetchColumn();
                    ?>
                    <p class="stat-number"><?php echo $voted; ?></p>
                </div>
                <div class="stat-card">
                    <h3>Taux de participation</h3>
                    <?php 
                    $participation = $total_voters > 0 ? round(($voted / $total_voters) * 100, 1) : 0;
                    ?>
                    <p class="stat-number"><?php echo $participation; ?>%</p>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Matricule</th>
                            <th>Nom Complet</th>
                            <th>Faculté</th>
                            <th>Email</th>
                            <th>Date d'inscription</th>
                            <th>Statut</th>
                            <th>Appareil enregistré</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($voters as $voter): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($voter['matricule']); ?></td>
                            <td><?php echo htmlspecialchars($voter['full_name']); ?></td>
                            <td><?php echo htmlspecialchars($voter['faculty'] ?? 'N/A'); ?></td>
                            <td><?php echo htmlspecialchars($voter['email'] ?? 'N/A'); ?></td>
                            <td><?php echo date('d/m/Y', strtotime($voter['created_at'])); ?></td>
                            <td>
                                <span class="status-badge status-<?php 
                                    echo $voter['has_voted'] ? 'voted' : 
                                         ($voter['device_fingerprint'] ? 'registered' : 'pending'); 
                                ?>">
                                    <?php echo $voter['status']; ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($voter['device_fingerprint']): ?>
                                    <span class="badge badge-success">✓</span>
                                <?php else: ?>
                                    <span class="badge badge-warning">✗</span>
                                <?php endif; ?>
                            </td>
                            <td class="action-buttons">
                                <a href="edit_voter.php?id=<?php echo $voter['id']; ?>" 
                                   class="btn btn-sm btn-edit">Modifier</a>
                                <?php if (!$voter['has_voted'] && $voter['device_fingerprint']): ?>
                                    <button onclick="resetDevice(<?php echo $voter['id']; ?>)" 
                                            class="btn btn-sm btn-warning">Réinitialiser appareil</button>
                                <?php endif; ?>
                                <button onclick="deleteVoter(<?php echo $voter['id']; ?>)" 
                                        class="btn btn-sm btn-danger">Supprimer</button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <a href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>" 
                           class="<?php echo $i === $page ? 'active' : ''; ?>">
                            <?php echo $i; ?>
                        </a>
                    <?php endfor; ?>
                </div>
            <?php endif; ?>
        </main>
    </div>
    
    <script>
    function resetDevice(voterId) {
        if (confirm("Réinitialiser l'appareil associé à ce votant ? Il pourra se reconnecter depuis un nouvel appareil.")) {
            fetch('reset_device.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ voter_id: voterId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Appareil réinitialisé avec succès');
                    location.reload();
                } else {
                    alert('Erreur: ' + data.message);
                }
            });
        }
    }
    
    function deleteVoter(voterId) {
        if (confirm("Supprimer définitivement ce votant ? Cette action est irréversible.")) {
            fetch('delete_voter.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({ voter_id: voterId })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Votant supprimé avec succès');
                    location.reload();
                } else {
                    alert('Erreur: ' + data.message);
                }
            });
        }
    }
    
    function exportToCSV() {
        window.location.href = 'export_voters.php';
    }
    </script>
</body>
</html>