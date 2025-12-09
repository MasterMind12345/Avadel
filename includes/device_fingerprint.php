<?php
function generateDeviceFingerprint() {
    $fingerprint = '';
    
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    
  
    
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $ip_parts = explode('.', $ip);
    if (count($ip_parts) >= 4) {
        $ip_masked = $ip_parts[0] . '.' . $ip_parts[1] . '.***.***';
    } else {
        $ip_masked = $ip;
    }
    
    $language = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
    
    
    $fingerprint_data = [
        'user_agent' => $user_agent,
        'ip_masked' => $ip_masked,
        'language' => $language
    ];
    
    return hash('sha256', json_encode($fingerprint_data));
}

function verifyDeviceFingerprint($voter_id, $device_fp) {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("
        SELECT device_fingerprint 
        FROM voters 
        WHERE id = ? AND is_active = 1
    ");
    $stmt->execute([$voter_id]);
    $voter = $stmt->fetch();
    
    if (!$voter) {
        return false;
    }
    
    if (empty($voter['device_fingerprint'])) {
        return 'NEW_DEVICE';
    }
    
    return hash_equals($voter['device_fingerprint'], $device_fp);
}

function associateDeviceToVoter($voter_id, $device_fp) {
    $pdo = getDBConnection();
    
    $stmt = $pdo->prepare("SELECT id FROM voters WHERE device_fingerprint = ? AND id != ?");
    $stmt->execute([$device_fp, $voter_id]);
    
    if ($stmt->rowCount() > 0) {
        return false; 
    }
    
    $stmt = $pdo->prepare("UPDATE voters SET device_fingerprint = ? WHERE id = ?");
    return $stmt->execute([$device_fp, $voter_id]);
}
?>