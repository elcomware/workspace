import { type Formatter } from '@/lib/format';
export type SpaceNode = {
    organization_id: number;
    owner_id: number;
    team_icon:
        | 'project'
        | 'people'
        | 'board'
        | 'document'
        | 'message'
        | 'chart'
        | null;
    writable: boolean;
    manageable: boolean;
    id: number;
    key: string;
    title: string;
    module: string;
    classification: string;
    visibility: string;
    restricted_root: boolean;
    quota_bytes: number;
    item_count: number;
    total_bytes: number;
    folder_count: number;
    has_children: boolean;
};

export type FolderNode = {
    id: number;
    library_id: number;
    parent_id: number | null;
    name: string;
    path: string;
    depth: number;
    inherit_access: boolean;
    item_count: number;
    total_bytes: number;
    has_children: boolean;
};

export type CollectionNode = {
    id: number;
    title: string;
    description: string | null;
    item_count: number;
};

export type GridItem = {
    id: number;
    title: string;
    kind: string;
    status: string;
    library_id: number;
    library: string;
    library_key: string;
    visibility: string;
    folder_id: number;
    folder: string;
    revision: number | null;
    filename: string;
    media_type: string;
    bytes: number;
    width_px: number | null;
    height_px: number | null;
    shared: boolean;
    published: boolean;
    renditions_ready: boolean;
    thumbs: Record<string, string>;
    trashed: boolean;
    updated_at: string | null;
};

export type InspectorPayload = {
    id: number;
    title: string;
    kind: string;
    status: string;
    library: {
        id: number;
        key: string;
        title: string;
        classification: string;
        visibility: string;
        restricted_root: boolean;
    };
    folder: { id: number; name: string; path: string } | null;
    owner: string;
    preview_url: string | null;
    download_url: string | null;
    is_image: boolean;
    is_pdf: boolean;
    is_video: boolean;
    has_hold: boolean;
    trashed: boolean;
    shared: boolean;
    published: boolean;
    slots?: {
        assigned: { key: string; label: string }[];
        options: {
            key: string;
            label: string;
            group: string;
            taken_by: string | null;
        }[];
        can_assign: boolean;
        reason: string | null;
    };
    stored_at: {
        disk: string;
        object_key: string;
        ulid: string | null;
        filename: string;
        media_type: string;
        bytes: number;
        sha256: string;
        scan_status: string;
        visibility: string;
        public_path: string | null;
        public_url: string | null;
        deduplicated: boolean;
        width_px: number | null;
        height_px: number | null;
    } | null;
    tags: string[];
    versions: {
        id: number;
        revision: number;
        note: string | null;
        filename: string;
        media_type: string;
        bytes: number;
        deduplicated: boolean;
        created_by: string;
        created_at: string | null;
    }[];
    usages: {
        asset_id: number;
        item_id: number | null;
        version_id: number | null;
        source_type: string;
        source_id: number;
        slot: string;
    }[];
    grants: {
        id: number;
        action: string;
        effect: string;
        scope: string;
        principal: string;
    }[];
    events: {
        id: number;
        action: string;
        outcome: string;
        actor: string;
        occurred_at: string;
        context: Record<string, unknown> | null;
    }[];
    rights: {
        rights_holder: string;
        license: string;
        permitted_use: string;
        public_use: boolean;
        starts: string;
        ends: string | null;
    } | null;
};

export type DoctorReport = {
    symlink_ok: boolean;
    spaces: {
        id: number;
        key: string;
        title: string;
        module: string;
        classification: string;
        visibility: string;
        restricted_root: boolean;
        items: number;
        bytes: number;
        rendition_bytes: number;
        published_copies: number;
        quota_bytes: number;
    }[];
    totals: {
        private_bytes: number;
        public_bytes: number;
        items: number;
        issues: number | null;
    };
    missing_files: { asset_id: number; object_key: string; disk: string }[];
    orphan_files: { disk: string; path: string; bytes: number }[];
    missing_renditions: { version_id: number; item_id: number }[];
    broken_public_links: { publication_id: number; public_path: string }[];
    bad_folder_paths: {
        folder_id: number;
        current: string;
        expected: string;
    }[];
};

export type Breadcrumb = { id: number; name: string };
export type ScopeMode =
    | 'browse'
    | 'recent'
    | 'shared'
    | 'collection'
    | 'trash'
    | 'storage';

export function formatBytes(formatter: Formatter, bytes: number): string {
    if (!Number.isFinite(bytes) || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${formatter.number(bytes)} B`;
    if (bytes < 1024 * 1024) return `${formatter.number(bytes / 1024, 1)} KB`;
    if (bytes < 1024 * 1024 * 1024)
        return `${formatter.number(bytes / (1024 * 1024), 2)} MB`;
    return `${formatter.number(bytes / (1024 * 1024 * 1024), 2)} GB`;
}

export function shortDate(
    formatter: Formatter,
    iso: string | null | undefined,
): string {
    return !iso || !Number.isFinite(Date.parse(iso))
        ? '—'
        : formatter.date(iso);
}

export function csrfToken(): string {
    if (typeof document === 'undefined') return '';
    return decodeURIComponent(
        document.cookie
            .split('; ')
            .find((c) => c.startsWith('XSRF-TOKEN='))
            ?.slice(11) ?? '',
    );
}
