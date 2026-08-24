/**
 * Patient Presence Tracker for Telehealth
 * 
 * This script periodically checks if patients are waiting in telehealth rooms
 * and updates the telehealth button color accordingly.
 */

const PatientTracker = (function() {
    // Private variables
    const POLLING_INTERVAL = 15000; // 15 seconds
    const DEFAULT_BUTTON_CLASS = 'btn-warning'; // Yellow button (default)
    const PATIENT_WAITING_CLASS = 'btn-success'; // Green button (patient waiting)
    let pollingTimer = null;
    
    // Private methods
    const checkPatientPresence = function() {
        // Get the telehealth button element
        const telehealthButton = document.getElementById('directconnectelehealth');
        
        // If button doesn't exist, stop polling
        if (!telehealthButton) {
            console.warn('Telehealth button not found, stopping presence check');
            stopPolling();
            return;
        }
        
        // Ensure we have a valid session
        top.restoreSession();
        
        // Check for patient presence via AJAX
        fetch('./modules/custom_modules/oe-telehealth-8x8-jitsi/public/api/patient_status.php', {
            method: 'GET',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            credentials: 'same-origin' // Send cookies for session authentication
        })
        .then(response => {
            if (!response.ok) {
                throw new Error('Network response was not ok');
            }
            return response.json();
        })
        .then(data => {
            // If we have active rooms with patients present
            if (data.active_rooms && data.active_rooms.length > 0) {
                // Change button to green
                telehealthButton.classList.remove(DEFAULT_BUTTON_CLASS);
                telehealthButton.classList.add(PATIENT_WAITING_CLASS);
                
                // Optional: Add tooltip with patient information
                const patientNames = data.active_rooms.map(room => room.patient_name).join(', ');
                telehealthButton.setAttribute('title', 'Patient(s) waiting: ' + patientNames);
                
                // Add a small badge with the count of waiting patients
                updateOrCreateBadge(telehealthButton, data.active_rooms.length);
                
            } else {
                // No patients waiting, revert to default yellow color
                telehealthButton.classList.remove(PATIENT_WAITING_CLASS);
                telehealthButton.classList.add(DEFAULT_BUTTON_CLASS);
                telehealthButton.setAttribute('title', 'Direct Telehealth');
                
                // Remove any badge if it exists
                const existingBadge = telehealthButton.querySelector('.patient-count-badge');
                if (existingBadge) {
                    existingBadge.remove();
                }
            }
        })
        .catch(error => {
            console.error('Error checking for patient presence:', error);
            // On error, keep default button appearance
        });
    };
    
    // Helper method to update or create a badge with patient count
    const updateOrCreateBadge = function(buttonElement, count) {
        let badge = buttonElement.querySelector('.patient-count-badge');
        
        // If badge doesn't exist, create it
        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'patient-count-badge badge badge-light ml-1';
            badge.style.fontSize = '0.8em';
            badge.style.position = 'relative';
            badge.style.top = '-1px';
            buttonElement.appendChild(badge);
        }
        
        // Update the badge text
        badge.textContent = count;
    };
    
    // Public methods
    return {
        /**
         * Start polling for patient presence
         */
        startPolling: function() {
            // First immediate check
            checkPatientPresence();
            
            // Then set up interval
            if (!pollingTimer) {
                pollingTimer = setInterval(checkPatientPresence, POLLING_INTERVAL);
                console.log('Patient presence polling started');
            }
        },
        
        /**
         * Stop polling for patient presence
         */
        stopPolling: function() {
            if (pollingTimer) {
                clearInterval(pollingTimer);
                pollingTimer = null;
                console.log('Patient presence polling stopped');
            }
        },
        
        /**
         * Force an immediate check for patient presence
         */
        checkNow: function() {
            checkPatientPresence();
        }
    };
})();

// Initialize the tracker when the DOM is fully loaded
document.addEventListener('DOMContentLoaded', function() {
    // Start polling after a short delay to ensure all elements are loaded
    setTimeout(function() {
        PatientTracker.startPolling();
    }, 1000);
});
