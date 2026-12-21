// @ts-nocheck-free port of prototype components/LibrarySample.astro (generated, then edited by hand).
import React from 'react';
import { Glyph } from './Glyph';
export function LibrarySample({ lang }: { lang: 'en' | 'fr' }) {
    const t = (en: string, fr: string) => (lang === 'fr' ? fr : en);
    return (
        <>
            <div className="library-sample" aria-hidden="true">
                <div className="library-window">
                    <div className="library-bar">
                        <Glyph name="book" />
                        <b>{t('Central Library', 'Bibliothèque centrale')}</b>
                        <i></i>
                    </div>
                    <div className="library-feature">
                        <div>
                            <span>{t('Reading club', 'Club de lecture')}</span>
                            <b>
                                {t('Saturday stories', 'Histoires du samedi')}
                            </b>
                        </div>
                        <svg
                            viewBox="0 0 200 200"
                            fill="none"
                            aria-hidden="true"
                        >
                            <circle cx="94" cy="97" r="83" fill="#f1bd63" />
                            <path
                                fill="#fef6dd"
                                d="M41 36c24-4 42 5 56 20 13-18 32-25 55-20v82c-26-3-42 7-55 21-12-15-34-24-56-21Z"
                            />
                            <path
                                d="M46 55c16 0 27 5 39 14m-39 0c16 0 27 5 39 14m-39 0c16 0 27 5 39 14m24-29c14-10 23-13 37-14m-37 28c14-10 23-13 37-14m-37 28c14-10 23-13 37-14M97 56v84"
                                stroke="#226451"
                                strokeWidth="2"
                            />
                            <path
                                fill="#eb6d4c"
                                d="M11 72c31 5 66 13 86 54 17-34 52-51 82-54v85c-38 1-61 6-82 24-27-18-54-24-86-24Z"
                            />
                            <path
                                stroke="#123f38"
                                strokeWidth="4"
                                d="M97 127v54"
                            />
                            <path
                                fill="#fcf5d8"
                                d="M50 105c2 14 12 26 24 28-14 1-18 7-22 18-3-13-11-21-23-25 13-1 18-8 21-21ZM136 104l5 14 15-3-10 13 10 9-16-2-5 15-5-13-16 8 10-16-8-7 15 1Z"
                            />
                        </svg>
                    </div>
                    <div className="library-info">
                        <span>
                            <Glyph name="people" />
                            {t('Ages 6 to 9', 'De 6 à 9 ans')}
                        </span>
                        <span>
                            <Glyph name="calendar" />
                            {t('Saturday at 10 am', 'Samedi à 10 h')}
                        </span>
                    </div>
                </div>
            </div>
        </>
    );
}
