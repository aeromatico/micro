/* Reemplaza títulos del panel según Ajustes → Apariencia del panel.
   Solo coincidencias exactas del texto completo; nunca toca campos ni datos. */
(function () {
    var source = document.getElementById('aero-panel-texts');
    if (!source) return;

    var map = JSON.parse(source.textContent);
    var targets = 'h1,h2,h3,h4,h5,.modal-title,.nav-label,.nav-tabs span.title,.section-title,' +
        '.breadcrumb li,.control-breadcrumb li,table.data thead th,.settings-list li,' +
        '.mm-group-title,[data-panel-text]';

    function swap(el) {
        var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
        var node;
        while ((node = walker.nextNode())) {
            var text = node.nodeValue.trim();
            if (text && Object.prototype.hasOwnProperty.call(map, text)) {
                node.nodeValue = node.nodeValue.replace(text, map[text]);
            }
        }
    }

    var pending = false;
    function run() {
        pending = false;
        document.querySelectorAll(targets).forEach(swap);
        var parts = document.title.split(' | ');
        if (map[parts[0]]) {
            parts[0] = map[parts[0]];
            document.title = parts.join(' | ');
        }
    }

    function schedule() {
        if (!pending) {
            pending = true;
            requestAnimationFrame(run);
        }
    }

    function start() {
        run();
        new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
    }

    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
    document.addEventListener('page:loaded', schedule);
})();
