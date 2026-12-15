import './bootstrap';

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!form.matches('form[data-billing-batch]')) return;

    event.preventDefault();
    const button = form.querySelector('button[type="submit"]');
    if (button.disabled) return;
    button.disabled = true;

    try {
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' } });
        if (response.redirected) {
            window.location.assign(response.url);
            return;
        }
        if (response.status === 409) {
            window.alert('Las facturas pendientes han cambiado. Revisa el lote antes de generarlo.');
            window.location.reload();
            return;
        }
        if (!response.ok) throw new Error();

        const download = document.createElement('a');
        download.href = URL.createObjectURL(await response.blob());
        download.download = response.headers.get('Content-Disposition')?.match(/filename="?([^";]+)/i)?.[1] ?? 'facturacion.txt';
        download.click();
        window.location.reload();
    } catch {
        button.disabled = false;
        window.alert('No se pudo confirmar la descarga. Actualiza la lista para comprobar el estado del lote.');
    }
});
