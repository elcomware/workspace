import type { ProductCategory } from '@/lib/product-categories';

export type CatalogueItem = {
    id: string;
    title: string;
    summary: string;
    service: string;
    price: number | null;
    image: string | null;
    category: ProductCategory | null;
    icon: string;
};

export type CatalogueCategory = ProductCategory | 'service' | 'all';
export type CatalogueMode = 'grid' | 'list';
export type CataloguePriceFilter = 'all' | 'priced' | 'quote';

function normalize(value: string) {
    return value
        .normalize('NFD')
        .replace(/\p{Diacritic}/gu, '')
        .toLocaleLowerCase();
}

export function filterCatalogue(
    items: readonly CatalogueItem[],
    category: CatalogueCategory,
    query: string,
    price: CataloguePriceFilter = 'all',
) {
    const words = normalize(query.trim()).split(/\s+/).filter(Boolean);
    return items.filter((item) => {
        const matchesCategory =
            category === 'all' ||
            (category === 'service'
                ? item.category === null
                : item.category === category);
        const copy = normalize(item.title + ' ' + item.summary);
        const matchesPrice =
            price === 'all' ||
            (price === 'priced' ? item.price !== null : item.price === null);
        return (
            matchesCategory &&
            matchesPrice &&
            words.every((word) => copy.includes(word))
        );
    });
}

export function categoryCount(
    items: readonly CatalogueItem[],
    category: CatalogueCategory,
) {
    return filterCatalogue(items, category, '').length;
}
