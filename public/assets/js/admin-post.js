// Ajoute le jeton anti-CSRF aux envois de l'administration.
(function () {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    const originalFetch = window.fetch.bind(window);

    window.fetch = function (url, options = {}) {
        const sameOrigin = new URL(url, document.baseURI).origin === window.location.origin;
        if (sameOrigin && (options.method || 'GET').toUpperCase() === 'POST') {
            const headers = new Headers(options.headers || {});
            headers.set('X-CSRF-Token', token);
            options = { ...options, headers };
        }
        return originalFetch(url, options);
    };

    // Action qui modifie des données : toujours en POST, jamais par un simple lien.
    window.postAdmin = function (url, question) {
        if (question && !confirm(question)) return;
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = url;
        const field = document.createElement('input');
        field.type = 'hidden';
        field.name = 'csrf';
        field.value = token;
        form.appendChild(field);
        document.body.appendChild(form);
        form.submit();
    };
})();
