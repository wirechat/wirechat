            const container = this.el;
            if (!container || !window.Intl?.DateTimeFormat) return false;

            try {
                const timeZone = Intl.DateTimeFormat().resolvedOptions().timeZone;
                if (!timeZone) return false;

                const locale = document.documentElement.lang || undefined;
                const timeFormatter = new Intl.DateTimeFormat(locale, {
                    timeZone,
                    hour: '2-digit',
                    minute: '2-digit',
                    hourCycle: 'h23',
                });
                // Date.UTC needs Gregorian years and digits JavaScript can read. Keep these options off the formatters used for display.
                const localDateFormatter = new Intl.DateTimeFormat(locale, {
                    calendar: 'gregory',
                    numberingSystem: 'latn',
                    timeZone,
                    year: 'numeric',
                    month: '2-digit',
                    day: '2-digit',
                });
                const weekdayFormatter = new Intl.DateTimeFormat(locale, {
                    timeZone,
                    weekday: 'long',
                });
                const olderDateFormatter = new Intl.DateTimeFormat(locale, {
                    timeZone,
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric',
                });
                const localCalendarDayNumber = (date) => {
                    const parts = Object.fromEntries(
                        localDateFormatter.formatToParts(date).map(({ type, value }) => [type, value]),
                    );

                    // Use local Gregorian parts as a UTC day number. DST days can be 23 or 25 hours.
                    return Date.UTC(
                        Number(parts.year),
                        Number(parts.month) - 1,
                        Number(parts.day),
                    ) / 86400000;
                };
                const separators = [...container.querySelectorAll('[data-wirechat-local-date-separator]')];
                const dates = separators.map((element) => {
                    const date = new Date(element.dataset.wirechatLocalDate);
                    return { element, date, dayNumber: localCalendarDayNumber(date) };
                });
                const timestampUpdates = [...container.querySelectorAll('[data-wirechat-timestamp]')].map((element) => ({
                    element,
                    formattedTime: timeFormatter.format(new Date(element.dataset.wirechatTimestamp)),
                }));

                const todayDayNumber = localCalendarDayNumber(new Date());
                let previousDayNumber = null;

                // The observer also sees our edits. Skip unchanged text to avoid an endless update loop.
                for (const { element, formattedTime } of timestampUpdates) {
                    if (element.textContent !== formattedTime) element.textContent = formattedTime;
                }

                for (const { element, date, dayNumber } of dates) {
                    const isNewLocalDay = dayNumber !== previousDayNumber;
                    const daysAgo = todayDayNumber - dayNumber;
                    element.style.display = isNewLocalDay ? 'flex' : 'none';

                    if (isNewLocalDay) {
                        let label = container.dataset.messageToday;

                        if (daysAgo === 1) {
                            label = container.dataset.messageYesterday;
                        } else if (daysAgo !== 0) {
                            label = daysAgo > 1 && daysAgo <= 7
                                ? weekdayFormatter.format(date)
                                : olderDateFormatter.format(date);
                        }

                        if (element.textContent !== label) element.textContent = label;
                    }

                    previousDayNumber = dayNumber;
                }

                return true;
            } catch (error) {
                // Keep the server-rendered fallback visible when local date formatting is unavailable.
                return false;
            }
