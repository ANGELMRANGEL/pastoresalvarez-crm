/**
 * Sistema de Notificaciones Toast
 * Proporciona una interfaz elegante para mostrar mensajes de éxito, error, info y advertencia.
 */

window.showToast = function(title, message, type = 'info', duration = 5000) {
    let container = document.getElementById('toast-container');
    
    // Crear el contenedor si no existe
    if (!container) {
        container = document.createElement('div');
        container.id = 'toast-container';
        document.body.appendChild(container);
    }
    
    // Crear el elemento del toast
    const toast = document.createElement('div');
    toast.className = `toast ${type}`;
    
    // Asignar icono según tipo
    let iconClass = 'fa-info-circle';
    if (type === 'success') iconClass = 'fa-check-circle';
    if (type === 'error') iconClass = 'fa-exclamation-circle';
    if (type === 'warning') iconClass = 'fa-exclamation-triangle';
    
    toast.innerHTML = `
        <i class="fas ${iconClass}"></i>
        <div class="toast-content">
            <div class="toast-title">${title}</div>
            <div class="toast-message">${message}</div>
        </div>
    `;
    
    // Agregar al contenedor (al principio para que lo nuevo aparezca arriba)
    container.insertBefore(toast, container.firstChild);
    
    // Función para remover el toast
    const removeToast = () => {
        toast.classList.add('hide');
        setTimeout(() => {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 500); // Mismo tiempo que la animación toastFadeOut
    };
    
    // Cerrar al hacer clic
    toast.onclick = removeToast;
    
    // Cerrar automáticamente después del tiempo especificado
    if (duration > 0) {
        setTimeout(removeToast, duration);
    }
};
