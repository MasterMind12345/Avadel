<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['voter_id']) || !isset($_SESSION['device_verified'])) {
    header('Location: login.php');
    exit();
}

$pdo = getDBConnection();
$stmt = $pdo->prepare("
    SELECT v.*, 
           (SELECT COUNT(*) FROM votes WHERE voter_id = v.id) as vote_count
    FROM voters v 
    WHERE v.id = ?
");
$stmt->execute([$_SESSION['voter_id']]);
$voter = $stmt->fetch();

if (!$voter || $voter['has_voted']) {
    header('Location: results.php');
    exit();
}

$stmt = $pdo->prepare("
    SELECT * FROM candidates 
    WHERE is_active = 1 
    ORDER BY position, full_name
");
$stmt->execute();
$candidates = $stmt->fetchAll();

$candidates_by_position = [];
foreach ($candidates as $candidate) {
    $candidates_by_position[$candidate['position']][] = $candidate;
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avadel - Tableau de bord</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="dashboard-container">
        <header class="dashboard-header">
            <h1>AVADEL - Système de Vote</h1>
            <div class="user-info">
                <span>Bienvenue, <strong><?php echo htmlspecialchars($voter['full_name']); ?></strong></span>
                <span>Matricule: <?php echo htmlspecialchars($voter['matricule']); ?></span>
                <a href="logout.php" class="btn btn-logout">Déconnexion</a>
            </div>
        </header>
        
        <main class="dashboard-main">
            <div class="welcome-message">
                <h2>Élections en cours</h2>
                <p>Vous pouvez voter pour chaque position. Une fois votre vote soumis, vous ne pourrez plus le modifier.</p>
                
                <?php if ($voter['vote_count'] > 0): ?>
                    <div class="alert alert-warning">
                        <p>Vous avez déjà voté pour <?php echo $voter['vote_count']; ?> position(s).</p>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="voting-section">
                <?php foreach ($candidates_by_position as $position => $position_candidates): ?>
                    <div class="position-group">
                        <h3><?php echo htmlspecialchars($position); ?></h3>
                        <div class="candidates-grid">
                            <?php foreach ($position_candidates as $candidate): ?>
                                <div class="candidate-card" data-candidate-id="<?php echo $candidate['id']; ?>">
                                    <?php if (!empty($candidate['photo_url'])): ?>
                                        <img src="<?php echo htmlspecialchars($candidate['photo_url']); ?>" 
                                             alt="<?php echo htmlspecialchars($candidate['full_name']); ?>"
                                             class="candidate-photo">
                                    <?php else: ?>
                                        <div class="candidate-photo placeholder">Photo</div>
                                    <?php endif; ?>
                                    
                                    <div class="candidate-info">
                                        <h4><?php echo htmlspecialchars($candidate['full_name']); ?></h4>
                                        <p class="candidate-matricule"><?php echo htmlspecialchars($candidate['matricule']); ?></p>
                                        <p class="candidate-description"><?php echo htmlspecialchars($candidate['description']); ?></p>
                                        
                                        <?php if (!empty($candidate['campaign_slogan'])): ?>
                                            <p class="candidate-slogan">"<?php echo htmlspecialchars($candidate['campaign_slogan']); ?>"</p>
                                        <?php endif; ?>
                                        
                                        <button class="btn btn-vote" 
                                                onclick="voteForCandidate(<?php echo $candidate['id']; ?>, '<?php echo $position; ?>')">
                                            Voter pour ce candidat
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </main>
        
        <footer class="dashboard-footer">
            <p>Système sécurisé AVADEL &copy; <?php echo date('Y'); ?></p>
            <p>Votre vote est anonyme et sécurisé. Appareil vérifié: ✓</p>
        </footer>
    </div>
    
    <div id="voteModal" class="modal">
        <div class="modal-content">
            <span class="close-modal">&times;</span>
            <h3>Confirmer votre vote</h3>
            <p id="modalMessage"></p>
            <div class="modal-actions">
                <button id="confirmVote" class="btn btn-primary">Confirmer</button>
                <button id="cancelVote" class="btn btn-secondary">Annuler</button>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/main.js"></script>
    <script>
    let selectedCandidateId = null;
    let selectedPosition = null;
    
    function voteForCandidate(candidateId, position) {
        selectedCandidateId = candidateId;
        selectedPosition = position;
        
        const candidateName = document.querySelector(`[data-candidate-id="${candidateId}"] h4`).textContent;
        document.getElementById('modalMessage').innerHTML = 
            `Êtes-vous sûr de vouloir voter pour <strong>${candidateName}</strong> comme ${position} ?<br><br>
             <small>Cette action est irréversible.</small>`;
        
        document.getElementById('voteModal').style.display = 'block';
    }
    
    document.getElementById('confirmVote').addEventListener('click', function() {
        if (!selectedCandidateId || !selectedPosition) return;
        
        fetch('../api/submit_vote.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({
                candidate_id: selectedCandidateId,
                position: selectedPosition
            })
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                alert('Vote enregistré avec succès !');
                window.location.reload();
            } else {
                alert('Erreur: ' + data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            alert('Une erreur est survenue');
        });
    });
    
    document.querySelector('.close-modal').addEventListener('click', function() {
        document.getElementById('voteModal').style.display = 'none';
    });
    
    document.getElementById('cancelVote').addEventListener('click', function() {
        document.getElementById('voteModal').style.display = 'none';
    });
    
    window.addEventListener('click', function(event) {
        const modal = document.getElementById('voteModal');
        if (event.target === modal) {
            modal.style.display = 'none';
        }
    });
    </script>
</body>
</html>