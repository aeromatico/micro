// viral. · /contratar: formulario para que las marcas contraten (Alpine + protocolo AJAX de October 4).
function viralPublish() {
  const boot = JSON.parse(document.getElementById('viral-publish-boot').textContent);
  return {
    boot, busy: false, done: null, errors: {}, formError: '',
    f: { track: '', title: '', description: '', rate_model: '', rate_amount: '', slots: 1, department: '', city: '', contact_name: '', company: '', phone: '', email: '', website: '' },
    init() { const t = new URLSearchParams(location.search).get('tipo'); if (boot.models[t]) this.setTrack(t); },
    setTrack(t) { this.f.track = t; this.f.rate_model = boot.models[t][0].k; },
    total() {
      const a = parseFloat(this.f.rate_amount);
      if (!(a > 0) || this.f.rate_model === 'commission_percent') return '';
      const unit = { per_second: 'por segundo', per_minute: 'por minuto', per_project: 'por proyecto', per_hour: 'por hora', commission_fixed: 'por venta' }[this.f.rate_model];
      return 'Bs ' + (Math.round(a * (1 + boot.fee / 100) * 100) / 100) + ' ' + unit;
    },
    async submit() {
      if (this.busy) return;
      this.busy = true; this.errors = {}; this.formError = '';
      try {
        const body = new URLSearchParams();
        Object.entries(this.f).forEach(([k, v]) => body.append(k, v ?? ''));
        const r = await fetch(location.pathname, { method: 'POST', credentials: 'same-origin', body,
          headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-AJAX-HANDLER': 'viralPublish::onSubmit', 'X-CSRF-TOKEN': boot.csrf, Accept: 'application/json' } });
        const j = await r.json().catch(() => ({}));
        const meta = j.__ajax || {};
        if (!r.ok || meta.ok === false) throw { message: meta.message || 'No pudimos procesar tu solicitud. Intenta de nuevo.', fields: Array.isArray(meta.invalid) ? {} : (meta.invalid || {}) };
        this.done = j.opportunity;
        window.scrollTo({ top: 0, behavior: 'smooth' });
      } catch (e) {
        this.errors = e.fields || {};
        this.formError = Object.keys(this.errors).length ? 'Revisa los datos marcados.' : (e.message || 'No pudimos enviar. Intenta de nuevo.');
      } finally { this.busy = false; }
    },
  };
}
