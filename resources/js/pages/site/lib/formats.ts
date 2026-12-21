// Regional formatting of [data-money|number|percent|date|time] fields, as the
// prototype's site/locale.ts does after each render.
import { defaultLocales, localeFormats } from './localeConfig';
import type { Lang } from './model';

const formatter =
    '[data-money],[data-number],[data-percent],[data-date],[data-time]';

export function watchFormats(lang: Lang): () => void {
    const config =
        defaultLocales.find((l) => l.id === lang) ?? defaultLocales[0];
    const formats = localeFormats(config);
    document.documentElement.dataset.locale = config.tag;
    const paint = (root: ParentNode) => {
        for (const field of root.querySelectorAll<HTMLElement>(formatter)) {
            if (
                field.childElementCount !== 0 ||
                field.closest('[translate=no],[contenteditable]')
            ) {
                continue;
            }

            const { money, number, percent, date, time } = field.dataset;
            const content =
                money !== undefined && Number.isFinite(+money)
                    ? formats.money(+money)
                    : number !== undefined && Number.isFinite(+number)
                      ? formats.number(+number)
                      : percent !== undefined && Number.isFinite(+percent)
                        ? formats.percent(+percent)
                        : date && Number.isFinite(Date.parse(date))
                          ? formats.date(date)
                          : time && Number.isFinite(Date.parse(time))
                            ? formats.time(time)
                            : undefined;

            if (content !== undefined && field.textContent !== content) {
                if (field.firstChild instanceof Text) {
                    field.firstChild.data = content;
                } else {
                    field.textContent = content;
                }
            }
        }
    };
    let queued = false;
    const observer = new MutationObserver(() => {
        if (queued) {
            return;
        }

        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            observer.disconnect();
            paint(document.body);
            observer.observe(document.body, {
                subtree: true,
                childList: true,
                characterData: true,
                attributes: true,
            });
        });
    });
    paint(document.body);
    observer.observe(document.body, {
        subtree: true,
        childList: true,
        characterData: true,
        attributes: true,
    });

    return () => observer.disconnect();
}
