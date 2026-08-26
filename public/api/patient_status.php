<?php

/**
 * Patient Status API Endpoint
 *
 * Returns information about patients currently present in telehealth rooms
 *
 * @package OeTelehealth8x8Jitsi
 * @author OpenEMR
 */

require_once dirname(__FILE__, 6) . "/globals.php";

use OpenEMR\Common\Logging\SystemLogger;
use OpenEMR\Common\Acl\AclMain;
use Juggernaut\Modules\OeTelehealth8x8Jitsi\Controller\Provider;

header('Content-Type: application/json; charset=utf-8');

// Create logger instance
$logger = new SystemLogger();

// Initialize response
$response = [
    'status' => 'error',
    'message' => '',
    'active_rooms' => []
];

// Check user has access to this functionality
if (!AclMain::aclCheckCore('admin', 'super')) {
    // For regular users, we'll check if they have access to the calendar
    if (!AclMain::aclCheckCore('patients', 'appt')) {
        $logger->error("Unauthorized access to telehealth patient status API");
        http_response_code(401);
        $response['message'] = 'Unauthorized';
        echo json_encode($response);
        exit;
    }
}

// Verify request method
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    $logger->error("Invalid request method for telehealth patient status API");
    http_response_code(405);
    $response['message'] = 'Method not allowed';
    echo json_encode($response);
    exit;
}

// Process the request
try {
    // Create provider controller to get patient status
    $providerController = new Provider();
    
    // Get active rooms with patients present (from last 30 minutes)
    $activeRooms = $providerController->getAllActiveRoomsWithPresence(30);
    
    // Filter for only rooms with patients currently present
    $activeRooms = array_filter($activeRooms, function($room) {
        return (int)$room['is_present'] === 1;
    });
    
    // Build response data
    $response = [
        'status' => 'success',
        'active_rooms' => array_values($activeRooms), // Reset array keys
        'count' => count($activeRooms),
        'timestamp' => date('Y-m-d H:i:s')
    ];
    
    // Perform cleanup of old records (older than 24 hours)
    // We do this here to avoid needing a separate cron job
    $providerController->cleanupOldRecords(24);
    
    // Return success response
    http_response_code(200);
    echo json_encode($response);
    
} catch (Exception $e) {
    // Log the error
    $logger->error("Error in telehealth patient status API", ['error' => $e->getMessage()]);
    
    // Return error response
    http_response_code(500);
    $response['message'] = 'Internal server error';
    echo json_encode($response);
}
