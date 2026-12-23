(() => {
    'use strict';
    const timeZone = document.querySelector('meta[name="app-timezone"]')?.content || 'Africa/Mogadishu';
    const calendar = new Intl.DateTimeFormat('en-GB', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit' });
    const dateParts = instant => Object.fromEntries(calendar.formatToParts(instant).filter(part => part.type !== 'literal').map(part => [part.type, part.value]));
    window.HospitalTime = Object.freeze({
        timeZone,
        today(instant = new Date()) {
            const p = dateParts(instant);
            return `${p.year}-${p.month}-${p.day}`;
        },
        calendarToday(instant = new Date()) {
            const p = dateParts(instant);
            // Patient age fields perform calendar arithmetic, independent of the browser's current day.
            return new Date(Number(p.year), Number(p.month) - 1, Number(p.day), 12);
        },
        displayDate(value) {
            const instant = /^\d{4}-\d{2}-\d{2}$/.test(String(value)) ? new Date(value + 'T12:00:00+03:00') : new Date(value);
            return new Intl.DateTimeFormat('en-GB', { timeZone, day: '2-digit', month: 'short', year: 'numeric' }).format(instant);
        },
        displayTime(value = new Date()) {
            return new Intl.DateTimeFormat('en-GB', { timeZone, hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23' }).format(new Date(value));
        },
    });
})();
