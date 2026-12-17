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
                const localDateFormatter = new Intl.DateTimeFormat('en-CA', {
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
                const localDateKey = (date) => {
                    const parts = Object.fromEntries(localDateFormatter.formatToParts(date).map(({ type, value }) => [type, value]));
                    return `${parts.year}-${parts.month}-${parts.day}`;
                };
                // Compare local calendar dates as UTC day numbers so DST days stay one calendar day.
                const dayNumber = (key) => {
                    const [year, month, day] = key.split('-').map(Number);
                    return Date.UTC(year, month - 1, day) / 86400000;
                };
                const timestamps = [...container.querySelectorAll('[data-wirechat-timestamp]')];
                const separators = [...container.querySelectorAll('[data-wirechat-local-date-separator]')];
                const dates = separators.map((separator) => {
                    const date = new Date(separator.dataset.wirechatLocalDate);
                    return { date, key: localDateKey(date) };
                });

                if (dates.some(({ date }) => Number.isNaN(date.getTime()))) return false;

                for (const timestamp of timestamps) {
                    const date = new Date(timestamp.dataset.wirechatTimestamp);
                    if (Number.isNaN(date.getTime())) return false;

                    const formattedTime = timeFormatter.format(date);
                    if (timestamp.textContent !== formattedTime) timestamp.textContent = formattedTime;
                }

                const todayKey = localDateKey(new Date());
                let previousKey = null;

                dates.forEach(({ date, key }, index) => {
                    const separator = separators[index];
                    const isNewLocalDay = key !== previousKey;
                    const daysAgo = dayNumber(todayKey) - dayNumber(key);
                    separator.style.display = isNewLocalDay ? 'flex' : 'none';

                    if (isNewLocalDay) {
                        let label = container.dataset.messageToday;

                        if (daysAgo === 1) {
                            label = container.dataset.messageYesterday;
                        } else if (daysAgo !== 0) {
                            label = daysAgo > 1 && daysAgo <= 7
                                ? weekdayFormatter.format(date)
                                : olderDateFormatter.format(date);
                        }

                        if (separator.textContent !== label) separator.textContent = label;
                    }

                    previousKey = key;
                });

                return true;
            } catch (error) {
                // Keep the server-rendered fallback visible when local date formatting is unavailable.
                return false;
            }
