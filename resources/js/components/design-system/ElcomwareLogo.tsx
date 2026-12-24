import { brandLogo, useMediaSlots } from '@/lib/media-slots';

/**
 * The official horizontal lockup, cropped to its artwork: the name spans
 * x=530…1570 and sits on the baseline y=312. The localised tagline is set below it.
 */
export function ElcomwareLogo({
    lang = 'en',
    adaptive = false,
}: {
    lang?: 'en' | 'fr';
    adaptive?: boolean;
}) {
    useMediaSlots();
    const tagline =
        lang === 'fr' ? 'Pensé pour votre métier' : 'Built for how you work';

    return (
        <svg
            className="ew-wordmark"
            viewBox="90 140 1500 300"
            width="210"
            height="42"
            role="img"
            aria-label={`Elcomware · ${tagline}`}
        >
            <image
                className={adaptive ? 'on-dark' : undefined}
                href={brandLogo(true)}
                width="2000"
                height="520"
            />
            {adaptive && (
                <image
                    className="on-light"
                    href={brandLogo()}
                    width="2000"
                    height="520"
                />
            )}
            <text
                x="534"
                y="398"
                textLength="1030"
                lengthAdjust="spacingAndGlyphs"
                fill={adaptive ? 'currentColor' : '#fffaf1'}
                fontFamily="Manrope, sans-serif"
                fontSize="64"
                fontWeight="620"
            >
                {tagline}
            </text>
        </svg>
    );
}
