<?php
session_start();
require_once '../config/database.php';
require_once '../includes/device_fingerprint.php';
require_once '../includes/functions.php';

if (isset($_SESSION['voter_id'])) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $matricule = trim($_POST['matricule'] ?? '');
    
    if (empty($matricule)) {
        $error = "Veuillez entrer votre matricule";
    } else {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("
            SELECT id, full_name, device_fingerprint, has_voted, is_active 
            FROM voters 
            WHERE matricule = ? 
            LIMIT 1
        ");
        $stmt->execute([$matricule]);
        $voter = $stmt->fetch();
        
        if ($voter) {
            if (!$voter['is_active']) {
                $error = "Votre compte est désactivé. Contactez l'administration.";
            } else if ($voter['has_voted']) {
                $error = "Vous avez déjà voté. Vous ne pouvez voter qu'une seule fois.";
            } else {
                $current_device_fp = generateDeviceFingerprint();
                
                if (empty($voter['device_fingerprint'])) {
                    if (associateDeviceToVoter($voter['id'], $current_device_fp)) {
                        $_SESSION['voter_id'] = $voter['id'];
                        $_SESSION['voter_name'] = $voter['full_name'];
                        $_SESSION['device_verified'] = true;
                        
                        logActivity('voter', $voter['id'], 'first_login', 'Première connexion - appareil associé');
                        
                        header('Location: dashboard.php');
                        exit();
                    } else {
                        $error = "Erreur lors de l'association de l'appareil. Contactez l'administration.";
                    }
                } else {
                    if (verifyDeviceFingerprint($voter['id'], $current_device_fp)) {
                        $_SESSION['voter_id'] = $voter['id'];
                        $_SESSION['voter_name'] = $voter['full_name'];
                        $_SESSION['device_verified'] = true;
                        
                        logActivity('voter', $voter['id'], 'login', 'Connexion réussie');
                        
                        header('Location: dashboard.php');
                        exit();
                    } else {
                        $error = "Appareil non autorisé. Vous devez utiliser l'appareil sur lequel vous vous êtes connecté pour la première fois.";
                    }
                }
            }
        } else {
            $error = "Matricule non trouvé. Contactez l'administration si vous pensez que c'est une erreur.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Avadel - Connexion Votant</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <div class="login-container">
        <div class="login-box">
            <div class="logo">
                <h1>AVADEL</h1>
                <p>Système de Vote Électronique</p>
            </div>
            
            <?php if ($error): ?>
                <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <div class="form-group">
                    <label for="matricule">Numéro de Matricule</label>
                    <input type="text" id="matricule" name="matricule" required 
                           placeholder="Ex: 22V1234" autofocus>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">Se connecter</button>
                </div>
            </form>
            
            <div class="login-footer">
                <p><strong>Important:</strong> Votre compte est lié à l'appareil que vous utilisez pour la première connexion. Vous ne pourrez pas vous connecter depuis un autre appareil.</p>
                <p>Si vous avez un problème, contactez l'administration.</p>
            </div>
        </div>
    </div>
    
    <script src="../assets/js/fingerprint.js"></script>
</body>
</html>