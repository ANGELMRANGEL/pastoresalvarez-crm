/**
 * modules/state.js
 * 
 * Este archivo centraliza el estado global de la aplicación para
 * facilitar la modularización y evitar colisiones.
 */

// --- Estado de la Vista ---
let currentActiveView = 'login-view';
let currentEtapa = 'alcance';
let userViewMode = 'DEFAULT'; 

// --- Datos de Usuario y Sesión ---
let currentUser = { id: null, nombre: null, rol: null, cedula: null };
let navigationStack = []; 

// Funciones globales de ayuda para roles
const hasRole = (roleName) => {
    if (!currentUser || !currentUser.roles_raw) return false;
    return currentUser.roles_raw.some(r => r && r.toLowerCase() === roleName.toLowerCase());
};

const hasRoleLike = (str) => {
    if (!currentUser || !currentUser.roles_raw) return false;
    return currentUser.roles_raw.some(r => r && r.toLowerCase().includes(str.toLowerCase()));
};
let cachedData = {}; 

// --- Datos de Soporte ---
let allAgeRanges = []; 
let allStatuses = { alcance: [], acompanamiento: [], formacion: [] }; 

// --- Referencias al DOM (Cacheadas) ---
// Nota: Se asume que estos IDs existen en el HTML cargado.
const footer = document.querySelector('.app-footer');
const loginForm = document.getElementById('login-form');
const loginError = document.getElementById('login-error');
const personList = document.getElementById('person-list');
const listTitle = document.getElementById('list-title');
const backNavBtn = document.getElementById('back-nav-btn');
const calendarLogoutBtn = document.getElementById('calendar-logout-btn');

// --- Referencias a Modales ---
const editPersonModal = document.getElementById('edit-person-modal');
const closeEditModalBtn = document.getElementById('close-edit-modal');
const editPersonForm = document.getElementById('edit-person-form');

// --- EXPOSICIÓN AL OBJETO WINDOW (PARA INTEGRACIÓN SPA/PWA) ---
window.currentActiveView = currentActiveView;
window.currentEtapa = currentEtapa;
window.userViewMode = userViewMode;
window.currentUser = currentUser;
window.navigationStack = navigationStack;
window.hasRole = hasRole;
window.hasRoleLike = hasRoleLike;
window.cachedData = cachedData;
window.allAgeRanges = allAgeRanges;
window.allStatuses = allStatuses;
window.footer = footer;
window.loginForm = loginForm;
window.loginError = loginError;
window.personList = personList;
window.listTitle = listTitle;
window.backNavBtn = backNavBtn;
window.calendarLogoutBtn = calendarLogoutBtn;
window.editPersonModal = editPersonModal;
window.closeEditModalBtn = closeEditModalBtn;
window.editPersonForm = editPersonForm;
