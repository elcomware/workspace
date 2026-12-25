/** Bilingual UI labels for the versioned editorial category allowlist. */
export const productCategories = {
    software: { label: 'Software products', icon: 'monitor' },
    'brand-templates': {
        label: 'Brand & stationery templates',
        icon: 'palette',
    },
    'books-guides': { label: 'Books & guides', icon: 'book' },
    'digital-resources': { label: 'Digital resources', icon: 'files' },
    training: { label: 'Training', icon: 'people' },
} as const;
export type ProductCategory = keyof typeof productCategories;

export function productCategory(value: unknown): ProductCategory | null {
    return typeof value === 'string' && Object.hasOwn(productCategories, value)
        ? (value as ProductCategory)
        : null;
}
