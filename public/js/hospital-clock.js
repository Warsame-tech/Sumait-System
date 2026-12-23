(() => {
    'use strict';
    const clocks = [...document.querySelectorAll('[data-hospital-clock]')];
    if (!clocks.length || !window.HospitalTime) return;
    const started = performance.now();
    const anchors = clocks.map(clock => ({ clock, epoch: Number(clock.dataset.serverTime) }));
    const refresh = () => {
        anchors.forEach(({ clock, epoch }) => {
            if (!Number.isFinite(epoch)) return;
            const instant = new Date(epoch + performance.now() - started);
            clock.dateTime = instant.toISOString();
            clock.textContent = `${window.HospitalTime.displayDate(instant)} · ${window.HospitalTime.displayTime(instant)} EAT`;
        });
    };
    refresh();
    window.setInterval(refresh, 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) refresh(); });
})();
