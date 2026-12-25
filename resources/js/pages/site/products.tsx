import { useState } from 'react';
import { useT } from '@/lib/i18n';
import { Combobox } from '@/components/design-system/Controls';
import {
    Grid2X2,
    List,
    Search,
    ArrowUpRight,
    SlidersHorizontal,
} from 'lucide-react';
import {
    productCategories,
    productCategory,
    type ProductCategory,
} from '@/lib/product-categories';
import { DevelopmentProducts } from './components/DevelopmentProducts';
import { Glyph } from './components/Glyph';
import { ProductCover } from './components/ProductCover';
import {
    ownLayout,
    SiteLayout,
    type SitePageProps,
} from './components/SiteLayout';
import {
    type CatalogueItem,
    type CatalogueCategory,
    type CatalogueMode,
    type CataloguePriceFilter,
    categoryCount,
    filterCatalogue,
} from './lib/public-catalogue';
import { money, offerDetailPath } from './lib/model';
import { usePage } from '@inertiajs/react';
import { usePageMeta } from './content/titles';
import '@styles/site/interior.css';
import '@styles/site/catalogue.css';

const categories: CatalogueCategory[] = [
    'all',
    ...(Object.keys(productCategories) as ProductCategory[]),
    'service',
];

function categoryOption(value: CatalogueCategory) {
    if (value === 'all') return { label: 'All offers', icon: 'grid' };
    if (value === 'service')
        return { label: 'Service offers', icon: 'briefcase' };
    return productCategories[value];
}

export default function Products({
    lang,
    path,
    contact,
    catalogue,
}: SitePageProps & { catalogue: CatalogueItem[] }) {
    const { t } = useT();
    const { title, description } = usePageMeta(lang, path);
    const { url } = usePage();
    const initial = new URLSearchParams(url.split('?')[1] ?? '').get(
        'category',
    );
    const [category, setCategory] = useState<CatalogueCategory>(
        initial === 'service' ? 'service' : (productCategory(initial) ?? 'all'),
    );
    const [query, setQuery] = useState('');
    const [mode, setMode] = useState<CatalogueMode>('grid');
    const [price, setPrice] = useState<CataloguePriceFilter>('all');
    const items = filterCatalogue(catalogue, category, query, price);
    const root = `/${lang}/`;
    function choose(value: CatalogueCategory) {
        setCategory(value);
        if (typeof window === 'undefined') return;
        const next = new URL(window.location.href);
        if (value === 'all') next.searchParams.delete('category');
        else next.searchParams.set('category', value);
        window.history.replaceState(window.history.state, '', next);
    }
    return (
        <SiteLayout
            lang={lang}
            path={path}
            contact={contact}
            title={title}
            description={description}
        >
            <div className="wrap pc-page">
                <header className="pc-heading">
                    <div>
                        <p className="eyebrow">{t('Elcomware catalogue')}</p>
                        <h1>{t('Products & service offers')}</h1>
                        <p>
                            {t(
                                'Explore published products, packages and practical support for the way you work.',
                            )}
                        </p>
                    </div>
                    <a className="btn outline" href={root + 'pricing/'}>
                        {t('Open the service planner')}{' '}
                        <Glyph name="arrow" size={19} />
                    </a>
                </header>
                <div className="pc-workbench">
                    <aside
                        className="pc-categories"
                        aria-labelledby="pc-categories-heading"
                    >
                        <h2 id="pc-categories-heading">
                            <SlidersHorizontal size={17} />{' '}
                            {t('Browse categories')}
                        </h2>
                        <div className="pc-category-mobile">
                            <Combobox
                                label={t('Browse categories')}
                                value={category}
                                options={categories.map((value) => ({
                                    value,
                                    label:
                                        t(categoryOption(value).label) +
                                        ' · ' +
                                        categoryCount(catalogue, value),
                                }))}
                                onChange={(value) => {
                                    const selection = categories.find(
                                        (entry) => entry === value,
                                    );
                                    if (selection) choose(selection);
                                }}
                            />
                        </div>
                        <div className="pc-category-list">
                            {categories.map((value) => {
                                const option = categoryOption(value);
                                return (
                                    <button
                                        type="button"
                                        key={value}
                                        aria-pressed={category === value}
                                        onClick={() => choose(value)}
                                    >
                                        <span className="pc-category-icon">
                                            <Glyph
                                                name={option.icon}
                                                size={21}
                                            />
                                        </span>
                                        <span>{t(option.label)}</span>
                                        <small>
                                            {categoryCount(catalogue, value)}
                                        </small>
                                    </button>
                                );
                            })}
                        </div>
                        <div className="pc-side-help">
                            <Glyph name="messages" size={27} />
                            <h3>{t('Something more specific?')}</h3>
                            <p>
                                {t(
                                    'Tell us what your team needs. We can prepare a tailored brief.',
                                )}
                            </p>
                            <a className="text-link" href={root + 'contact/'}>
                                {t('Discuss a project')}{' '}
                                <Glyph name="arrow" size={15} />
                            </a>
                        </div>
                    </aside>
                    <section
                        className="pc-results"
                        aria-labelledby="pc-results-heading"
                    >
                        <div className="pc-results-head">
                            <div>
                                <h2 id="pc-results-heading">
                                    {t(categoryOption(category).label)}
                                </h2>
                                <p role="status">
                                    {t(':count published offers', {
                                        count: items.length,
                                    })}
                                </p>
                            </div>
                            <label className="pc-search">
                                <Search size={18} />
                                <input
                                    type="search"
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder={t('Find an offer')}
                                    aria-label={t('Find an offer')}
                                />
                            </label>
                            <div className="pc-price-filter">
                                <Combobox
                                    label={t('Filter by price')}
                                    options={[
                                        {
                                            value: 'all',
                                            label: t('All prices'),
                                        },
                                        {
                                            value: 'priced',
                                            label: t('Starting price'),
                                        },
                                        {
                                            value: 'quote',
                                            label: t('Quote needed'),
                                        },
                                    ]}
                                    value={price}
                                    onChange={(value) =>
                                        setPrice(
                                            value === 'priced' ||
                                                value === 'quote'
                                                ? value
                                                : 'all',
                                        )
                                    }
                                />
                            </div>
                            <div
                                className="pc-view-toggle"
                                role="group"
                                aria-label={t('Catalogue view')}
                            >
                                <button
                                    type="button"
                                    aria-label={t('Grid view')}
                                    aria-pressed={mode === 'grid'}
                                    onClick={() => setMode('grid')}
                                >
                                    <Grid2X2 size={18} />
                                </button>
                                <button
                                    type="button"
                                    aria-label={t('List view')}
                                    aria-pressed={mode === 'list'}
                                    onClick={() => setMode('list')}
                                >
                                    <List size={18} />
                                </button>
                            </div>
                        </div>
                        {items.length === 0 ? (
                            <div className="pc-empty">
                                <Glyph name="search" size={38} />
                                <h3>
                                    {query.trim() || price !== 'all'
                                        ? t('No matching offers')
                                        : t(
                                              'No published offers in this category',
                                          )}
                                </h3>
                                <p>
                                    {t(
                                        'Browse the full catalogue or discuss what you need with our team.',
                                    )}
                                </p>
                                <button
                                    className="btn outline"
                                    type="button"
                                    onClick={() => {
                                        choose('all');
                                        setQuery('');
                                        setPrice('all');
                                    }}
                                >
                                    {t('View all offers')}
                                </button>
                            </div>
                        ) : (
                            <div className="pc-items" data-mode={mode}>
                                {items.map((item) => {
                                    const href = offerDetailPath(
                                        lang,
                                        item.id,
                                        item.title,
                                    );
                                    if (!href) return null;
                                    return (
                                        <article
                                            className="pc-card"
                                            key={item.id}
                                        >
                                            <a
                                                className="pc-card-image"
                                                href={href}
                                                aria-label={item.title}
                                            >
                                                <ProductCover
                                                    image={item.image}
                                                    icon={item.icon}
                                                />
                                            </a>
                                            <div className="pc-card-copy">
                                                <span className="pc-badge">
                                                    <Glyph
                                                        name={
                                                            item.category
                                                                ? productCategories[
                                                                      item
                                                                          .category
                                                                  ].icon
                                                                : 'briefcase'
                                                        }
                                                        size={16}
                                                    />{' '}
                                                    {t(
                                                        item.category
                                                            ? productCategories[
                                                                  item.category
                                                              ].label
                                                            : 'Service offer',
                                                    )}
                                                </span>
                                                <h3>
                                                    <a href={href}>
                                                        {item.title}
                                                    </a>
                                                </h3>
                                                {item.summary && (
                                                    <p>{item.summary}</p>
                                                )}
                                                <div className="pc-card-foot">
                                                    <div className="pc-price">
                                                        {item.price === null ? (
                                                            <strong>
                                                                {t(
                                                                    'Quote needed',
                                                                )}
                                                            </strong>
                                                        ) : (
                                                            <>
                                                                <small>
                                                                    {t(
                                                                        'Indicative starting price',
                                                                    )}
                                                                </small>
                                                                <strong
                                                                    data-money={
                                                                        item.price
                                                                    }
                                                                >
                                                                    {money(
                                                                        item.price,
                                                                        lang,
                                                                    )}
                                                                </strong>
                                                            </>
                                                        )}
                                                    </div>
                                                    <a
                                                        className="pc-details-link"
                                                        href={href}
                                                        aria-label={
                                                            t('View details') +
                                                            ': ' +
                                                            item.title
                                                        }
                                                    >
                                                        <ArrowUpRight
                                                            size={20}
                                                        />
                                                        <span>
                                                            {t('View details')}
                                                        </span>
                                                    </a>
                                                </div>
                                            </div>
                                        </article>
                                    );
                                })}
                            </div>
                        )}
                    </section>
                </div>
                <DevelopmentProducts lang={lang} />
            </div>
        </SiteLayout>
    );
}
Products.layout = ownLayout;
