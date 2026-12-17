import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import vm from 'node:vm';

const source = readFileSync(new URL('../../resources/views/livewire/chat/partials/localize-times-js.blade.php', import.meta.url), 'utf8');

function renderInBrowserTimeZone({ timeZone, now, timestamps, lang = 'de' }) {
    const fixedNow = Date.parse(now);
    class FixedDate extends Date {
        constructor(...args) {
            super(...(args.length === 0 ? [fixedNow] : args));
        }

        static now() {
            return fixedNow;
        }
    }

    function BrowserDateTimeFormat(locale, options) {
        if (arguments.length === 0) {
            return { resolvedOptions: () => ({ timeZone }) };
        }

        return new Intl.DateTimeFormat(locale, options);
    }

    const browserIntl = { DateTimeFormat: BrowserDateTimeFormat };
    const window = { Intl: browserIntl };
    const makeTextElement = (dataset, textContent, style = {}) => ({
        dataset,
        style,
        textContent,
    });
    const timestampNodes = timestamps.map((timestamp) => makeTextElement({ wirechatTimestamp: timestamp }, '12:00'));
    const separatorNodes = timestamps.map((timestamp) => makeTextElement({ wirechatLocalDate: timestamp }, 'Server date', { display: 'flex' }));
    const container = {
        dataset: { messageToday: 'Heute', messageYesterday: 'Gestern' },
        querySelectorAll(selector) {
            if (selector === '[data-wirechat-timestamp]') return timestampNodes;
            if (selector === '[data-wirechat-local-date-separator]') return separatorNodes;

            return [];
        },
    };
    const context = vm.createContext({
        Date: FixedDate,
        Intl: browserIntl,
        document: { documentElement: { lang } },
        window,
    });
    const localize = vm.runInContext(`(function () {${source}\n})`, context);
    const succeeded = localize.call({ el: container });

    return {
        succeeded,
        times: timestampNodes.map(({ textContent }) => textContent),
        labels: separatorNodes.map(({ textContent }) => textContent),
        displays: separatorNodes.map(({ style }) => style.display),
        container,
        timestampNodes,
        separatorNodes,
        localize,
    };
}

test('formats message times in browser time zones, including quarter-hour offsets', async (t) => {
    const scenarios = [
        ['Berlin winter', 'Europe/Berlin', '2026-01-15T12:00:00Z', '13:00'],
        ['Berlin summer', 'Europe/Berlin', '2026-07-15T12:00:00Z', '14:00'],
        ['New York winter', 'America/New_York', '2026-01-15T12:00:00Z', '07:00'],
        ['Kathmandu', 'Asia/Kathmandu', '2026-01-15T12:00:00Z', '17:45'],
        ['Berlin local midnight', 'Europe/Berlin', '2026-01-15T23:15:00Z', '00:15'],
    ];

    for (const [name, timeZone, timestamp, expected] of scenarios) {
        await t.test(name, () => {
            const result = renderInBrowserTimeZone({
                timeZone,
                now: '2026-01-16T12:00:00Z',
                timestamps: [timestamp],
            });

            assert.equal(result.succeeded, true);
            assert.equal(result.times[0], expected);
        });
    }
});

test('merges UTC dates that share a local day and splits UTC dates that cross local midnight', () => {
    const merged = renderInBrowserTimeZone({
        timeZone: 'Europe/Berlin',
        now: '2026-01-02T12:00:00Z',
        timestamps: ['2026-01-01T23:30:00Z', '2026-01-02T00:30:00Z'],
    });

    assert.deepEqual(merged.times, ['00:30', '01:30']);
    assert.deepEqual(merged.displays, ['flex', 'none']);
    assert.equal(merged.labels[0], 'Heute');

    const split = renderInBrowserTimeZone({
        timeZone: 'Europe/Berlin',
        now: '2026-01-02T12:00:00Z',
        timestamps: ['2026-01-01T21:30:00Z', '2026-01-01T23:30:00Z'],
    });

    assert.deepEqual(split.times, ['22:30', '00:30']);
    assert.deepEqual(split.displays, ['flex', 'flex']);
    assert.deepEqual(split.labels, ['Gestern', 'Heute']);
});

test('uses today, yesterday, weekday, and older-date labels from local calendar days', () => {
    const result = renderInBrowserTimeZone({
        timeZone: 'Europe/Berlin',
        now: '2026-01-15T12:00:00Z',
        timestamps: [
            '2026-01-15T11:00:00Z',
            '2026-01-14T12:00:00Z',
            '2026-01-10T12:00:00Z',
            '2026-01-01T12:00:00Z',
        ],
    });

    assert.deepEqual(result.labels, ['Heute', 'Gestern', 'Samstag', '01.01.2026']);
});

test('formats the daylight-saving transition without a duplicate local-day separator', () => {
    const result = renderInBrowserTimeZone({
        timeZone: 'Europe/Berlin',
        now: '2026-03-29T12:00:00Z',
        timestamps: ['2026-03-29T00:59:00Z', '2026-03-29T01:00:00Z'],
    });

    assert.deepEqual(result.times, ['01:59', '03:00']);
    assert.deepEqual(result.displays, ['flex', 'none']);
});

test('reapplies server-rendered fallback text after a Livewire morph changes it', () => {
    const result = renderInBrowserTimeZone({
        timeZone: 'Europe/Berlin',
        now: '2026-01-15T12:00:00Z',
        timestamps: ['2026-01-15T12:00:00Z'],
    });

    result.timestampNodes[0].textContent = '12:00';
    result.separatorNodes[0].textContent = 'Donnerstag';

    assert.equal(result.localize.call({ el: result.container }), true);
    assert.equal(result.timestampNodes[0].textContent, '13:00');
    assert.equal(result.separatorNodes[0].textContent, 'Heute');
});

test('keeps server-rendered content when the browser has no Intl support', () => {
    const result = renderInBrowserTimeZone({
        timeZone: 'Europe/Berlin',
        now: '2026-01-15T12:00:00Z',
        timestamps: ['2026-01-15T12:00:00Z'],
    });

    result.timestampNodes[0].textContent = '12:00';
    result.separatorNodes[0].textContent = 'Server date';
    const context = vm.createContext({
        Date,
        Intl: {},
        document: { documentElement: { lang: 'de' } },
        window: { Intl: {} },
    });
    const localize = vm.runInContext(`(function () {${source}\n})`, context);

    assert.equal(localize.call({ el: result.container }), false);
    assert.equal(result.timestampNodes[0].textContent, '12:00');
    assert.equal(result.separatorNodes[0].textContent, 'Server date');
});
