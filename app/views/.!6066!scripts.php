<script>
    document.addEventListener('DOMContentLoaded', () => {
        // --- SELECTORES COMUNES ---
        const btnBiometric = document.getElementById('btn-biometric-login');
        const btnLogin = document.querySelector('.btn-login');
        const containerBiometric = document.getElementById('biometric-container');
        const switchCheck = document.getElementById('activate-bio-check');
        const registerWrapper = document.getElementById('bio-register-wrapper');
        const forgetWrapper = document.getElementById('bio-forget-wrapper');
        const btnForgetBio = document.getElementById('btn-forget-bio');
        const userInput = document.getElementById('userInput');
        const pinInput = document.getElementById('pin');
        
        const notifyModal = document.getElementById('notification-confirm-modal');
        const notifyYesBtn = document.getElementById('notify-confirm-yes-btn');
        const notifyLaterBtn = document.getElementById('notify-confirm-later-btn');
        const btnManualNotifyEls = document.querySelectorAll('.btn-manual-notify');
        const badgeEls = document.querySelectorAll('.notification-badge');
        
        const dataView = document.getElementById('data-view');
        
        const notesLink = document.getElementById('notes-link');
        const notesModal = document.getElementById('notes-modal');
        const closeNotesBtn = document.getElementById('close-notes-modal');
        const saveNotesBtn = document.getElementById('save-notes-btn');
        const notesTextarea = document.getElementById('notes-textarea');
        const notesStatus = document.getElementById('notes-status');



