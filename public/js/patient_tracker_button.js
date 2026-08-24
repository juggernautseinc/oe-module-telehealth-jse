/**
 * Patient Tracker Telehealth Alert Button Script
 * 
 * This script injects telehealth alert buttons into the patient tracker page
 * for patients with telehealth appointments. When clicked, it sends a text
 * message to the patient indicating the doctor will be with them soon.
 * 
 * @package OpenEMR
 * @author Sherwin Gaddis <sherwingaddis@gmail.com>
 * @license All rights reserved
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initial run after a short delay to let the table load
    setTimeout(function() {
        initTelehealthButtons();
    }, 1000);
    
    // Set up hooks for table refresh functions
    setupFunctionHooks();
});

/**
 * Set up function hooks for patient tracker page functions
 */
function setupFunctionHooks() {
    // Hook into refreshMe if it exists
    if (typeof window.refreshMe === 'function') {
        window.originalRefreshMe = window.refreshMe;
        window.refreshMe = function(fromTimer) {
            window.originalRefreshMe(fromTimer);
            setTimeout(function() {
                initTelehealthButtons();
            }, 1000);
        };
    }
    
    // Hook into drawTable if it exists
    if (typeof window.drawTable === 'function') {
        window.originalDrawTable = window.drawTable;
        window.drawTable = function(data) {
            window.originalDrawTable(data);
            setTimeout(function() {
                initTelehealthButtons();
            }, 500);
        };
    }
}

/**
 * Initialize telehealth buttons on all tables
 */
function initTelehealthButtons() {
    // Try different table selectors to ensure we find the right one
    const tables = document.querySelectorAll('table');
    tables.forEach(function(table) {
        addAlertButtons(table);
    });
}

/**
 * Process all rows in a table and add alert buttons where needed
 * @param {HTMLElement} table The table to process
 */
function addAlertButtons(table) {
    // Find all rows in the table
    const rows = table.querySelectorAll('tr');
    
    // Process each row
    rows.forEach(function(row) {
        // Skip header rows
        if (row.parentNode.tagName === 'THEAD') {
            return;
        }
        
        // Skip if button already exists in this row
        if (row.querySelector('.telehealth-alert-button')) {
            return;
        }
        
        // Check for telehealth appointment
        let visitTypeFound = false;
        const cells = row.querySelectorAll('td');
        
        // Skip if row has no cells
        if (cells.length === 0) {
            return;
        }
        
        // First check the data-apptcatname attribute
        const categoryName = row.getAttribute('data-apptcatname');
        if (categoryName && categoryName.toLowerCase().includes('telehealth')) {
            visitTypeFound = true;
        }
        
        // Also check cell content as fallback
        if (!visitTypeFound) {
            cells.forEach(function(cell, cellIdx) {
                if (cell.textContent && cell.textContent.toLowerCase().includes('telehealth')) {
                    visitTypeFound = true;
                }
            });
        }
        
        if (visitTypeFound) {
            // Get the patient ID from the first cell
            const pidCell = cells[0];
            if (pidCell) {
                const pid = pidCell.textContent.trim();
                
                // Patient name should be in the 3rd cell (index 2)
                const patientCell = cells.length > 2 ? cells[2] : null;
                if (patientCell) {
                    // Create a button for sending alerts
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'btn btn-sm btn-info ml-2 telehealth-alert-button';
                    button.title = 'Send telehealth alert to patient';
                    button.innerHTML = '<i class="fa fa-bell"></i> Alert';
                    button.addEventListener('click', function(e) {
                        e.preventDefault();
                        e.stopPropagation();
                        sendPatientAlert(pid);
                    });
                    
                    // Append button to patient cell
                    patientCell.appendChild(button);
                }
            }
        }
    });
}

/**
 * Opens a dialog to send alert message to patient
 * @param {string} pid Patient ID
 */
function sendPatientAlert(pid) {
    let btnClose = xl('Close');
    let title = xl('Tele-Health Meeting Alert');
    let url = top.webroot_url + '/interface/modules/custom_modules/text-messaging-app/public/index.php/texting/sendPatientAlert/' + pid;

    // Use the dlgopen function to open a modal dialog
    dlgopen(url, '', 'modal-md', 400, '', title, {
        buttons: [
            {text: btnClose, close: true, style: 'secondary btn-sm'}
        ]
    });
}
