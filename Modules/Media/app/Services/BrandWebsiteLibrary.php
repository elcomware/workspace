<?php

namespace Modules\Media\Services;

use App\Models\Membership;
use App\Models\Organization;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Media\Models\MediaFolder;
use Modules\Media\Models\MediaItem;
use Modules\Media\Models\MediaLibrary;

/**
 * Files the official brand kit into the Brand space and the website assets
 * into Website & CMS from Modules/Media/database/seeders/assets, so seeding
 * never depends on docs/ or public/. Idempotent: items are keyed by title,
 * identical bytes never produce a second item, changed bytes become a new version.
 */
final class BrandWebsiteLibrary
{
    /** Old brand items and the official file that replaces each as a new version. */
    private const array LEGACY_BRAND = [
        'Elcomware Wordmark (Light)' => ['svg/elcomware_logo_horizontal_color_dark_text.svg', 'Logos/Colour'],
        'Elcomware Wordmark (Dark)' => ['svg/elcomware_logo_horizontal_color_white_text.svg', 'Logos/Colour'],
        'Elcomware Monogram Mark' => ['svg/elcomware_mark_color.svg', 'Marks & app icons'],
        'Elcomware Favicon' => ['svg/elcomware_app_icon_dark.svg', 'Marks & app icons'],
    ];

    /** Brand folders whose items are published (the rest stays internal). */
    private const array PUBLISHED_BRAND = ['Logos', 'Marks & app icons', 'Social & banners', 'Desktop & tray icons'];

    /** Website images: file => [title, folder]. */
    private const array WEBSITE_IMAGES = [
        'atelier.webp' => ['Atelier Workspace', 'Heroes & banners'],
        'console.webp' => ['Console Interface', 'Heroes & banners'],
        'studio-1536.webp' => ['Studio Overview', 'Heroes & banners'],
        'kit.webp' => ['Brand & Product Kit', 'Pages/products'],
        'environment-1536.webp' => ['Environment Showcase', 'Pages/services'],
        'identity-1536.webp' => ['Identity Showcase', 'Pages/services'],
        'technology-1536.webp' => ['Technology Stack', 'Pages/services'],
        'school-1536.webp' => ['Education Platform', 'Pages/work'],
    ];

    private const array VIDEO = [
        'elcomware-film.webp' => ['Elcomware Film Poster', 'Video'],
        'elcomware.mp4' => ['Elcomware Film (MP4)', 'Video'],
        'elcomware.webm' => ['Elcomware Film (WebM)', 'Video'],
    ];

    public function __construct(
        private readonly LibraryIngest $ingest,
        private readonly PublicCopies $copies,
        private readonly SlotDefaults $defaults,
    ) {}

    public static function defaultAssetsPath(): string
    {
        return base_path('Modules/Media/database/seeders/assets');
    }

    /**
     * @return array<string, int>
     */
    public function seed(Organization $org, Membership $actor, ?string $assets = null): array
    {
        $assets ??= self::defaultAssetsPath();
        $stats = ['created' => 0, 'versioned' => 0, 'moved' => 0, 'duplicate' => 0, 'unchanged' => 0, 'published' => 0, 'slots' => 0];
        $libraries = MediaLibrary::query()->where('organization_id', $org->id)->get()->keyBy('code');

        $website = $libraries->get('website');
        if ($website instanceof MediaLibrary && $website->allowsPublicCopies() && is_dir($assets.'/website')) {
            $this->renameFolder($website, 'Hero & Banners', 'Heroes & banners');
            foreach ($this->websiteFiles($assets.'/website') as [$file, $title, $folder]) {
                $this->add($org, $website, $actor, $folder, $title, $file, true, $stats);
            }
            $this->removeIfEmpty($website, 'Hero & Banners');
        }

        $brand = $libraries->get('brand');
        if ($brand instanceof MediaLibrary && $brand->allowsPublicCopies() && is_dir($assets.'/brand')) {
            $this->renameFolder($brand, 'Logos & Marks', 'Logos');
            $this->legacyBrand($org, $brand, $actor, $assets.'/brand', $stats);
            foreach ($this->brandFiles($assets.'/brand') as [$file, $title, $folder]) {
                $publish = in_array(explode('/', $folder)[0], self::PUBLISHED_BRAND, true);
                $this->add($org, $brand, $actor, $folder, $title, $file, $publish, $stats);
            }
            // Items left in a legacy folder that no official file replaces belong with the marks.
            $this->moveLegacyItems($brand, $actor);
        }

        $stats['slots'] = count($this->defaults->assign($org->id, $actor->id));

        return $stats;
    }

    /** @param  array{created: int, versioned: int, moved: int, duplicate: int, unchanged: int, published: int, slots: int}  $stats */
    private function add(Organization $org, MediaLibrary $library, Membership $actor, string $folder, string $title, string $file, bool $publish, array &$stats): void
    {
        $result = $this->ingest->file($org, $library, $folder, $actor, $title, basename($file), (string) file_get_contents($file));
        $stats[$result['action']]++;
        $item = $result['item'];
        if ($publish && $item->trashed_at === null && (! $this->copies->isPublished($item) || $result['action'] === 'versioned')) {
            $this->copies->publish($item);
            $stats['published']++;
        }
    }

    /** @param  array{created: int, versioned: int, moved: int, duplicate: int, unchanged: int, published: int, slots: int}  $stats */
    private function legacyBrand(Organization $org, MediaLibrary $brand, Membership $actor, string $dir, array &$stats): void
    {
        foreach (self::LEGACY_BRAND as $oldTitle => [$relative, $folder]) {
            $file = $dir.'/'.$relative;
            $old = MediaItem::query()->where('library_id', $brand->id)->whereNull('trashed_at')->whereRaw('lower(title) = ?', [mb_strtolower($oldTitle)])->first();
            if (! $old instanceof MediaItem || ! is_file($file)) {
                continue;
            }
            $newTitle = $this->brandTitle($file);
            $taken = MediaItem::query()->where('library_id', $brand->id)->whereRaw('lower(title) = ?', [mb_strtolower($newTitle)])->exists();
            if (! $taken) {
                $old->forceFill(['title' => $newTitle])->save();
            }
        }
    }

    private function moveLegacyItems(MediaLibrary $brand, Membership $actor): void
    {
        $legacy = MediaFolder::query()->where('library_id', $brand->id)->whereNull('parent_id')->whereNull('trashed_at')
            ->whereRaw('lower(name) = ?', ['logos & marks'])->first();
        if (! $legacy instanceof MediaFolder) {
            return;
        }
        $target = $this->ingest->folder($brand, 'Marks & app icons', $actor->id);
        MediaItem::query()->where('folder_id', $legacy->id)->update(['folder_id' => $target->id]);
        if (! MediaFolder::query()->where('parent_id', $legacy->id)->exists()) {
            $legacy->delete();
        }
    }

    private function removeIfEmpty(MediaLibrary $library, string $name): void
    {
        $folder = MediaFolder::query()->where('library_id', $library->id)->whereNull('parent_id')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($folder instanceof MediaFolder
            && ! MediaItem::query()->where('folder_id', $folder->id)->exists()
            && ! MediaFolder::query()->where('parent_id', $folder->id)->exists()) {
            $folder->delete();
        }
    }

    private function renameFolder(MediaLibrary $library, string $from, string $to): void
    {
        $old = MediaFolder::query()->where('library_id', $library->id)->whereNull('parent_id')->whereNull('trashed_at')->whereRaw('lower(name) = ?', [mb_strtolower($from)])->first();
        $exists = MediaFolder::query()->where('library_id', $library->id)->whereNull('parent_id')->whereNull('trashed_at')->whereRaw('lower(name) = ?', [mb_strtolower($to)])->exists();
        if ($old instanceof MediaFolder && ! $exists) {
            $old->forceFill(['name' => $to])->save();
        }
    }

    /** @return list<array{0: string, 1: string, 2: string}> file, title, folder path */
    private function websiteFiles(string $dir): array
    {
        $out = [];
        foreach (self::WEBSITE_IMAGES as $name => [$title, $folder]) {
            if (is_file($dir.'/images/'.$name)) {
                $out[] = [$dir.'/images/'.$name, $title, $folder];
            }
        }
        foreach (self::VIDEO as $name => [$title, $folder]) {
            if (is_file($dir.'/video/'.$name)) {
                $out[] = [$dir.'/video/'.$name, $title, $folder];
            }
        }
        foreach (['en', 'fr', 'ar'] as $locale) {
            foreach (File::files($dir.'/downloads/'.$locale) as $f) {
                $stem = pathinfo($f->getFilename(), PATHINFO_FILENAME);
                $ext = strtolower($f->getExtension());
                $base = Str::headline(Str::beforeLast($stem, '-'.$locale));
                $title = $ext === 'jpg' ? $base.' ('.strtoupper($locale).') preview' : $base.' ('.strtoupper($locale).', '.strtoupper($ext).')';
                $out[] = [$f->getPathname(), $title, 'Downloads/'.$locale];
            }
        }
        if (is_dir($dir.'/social')) {
            foreach (File::files($dir.'/social') as $f) {
                $out[] = [$f->getPathname(), $this->brandTitle($f->getPathname()), 'Social sharing'];
            }
        }

        return $out;
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function brandFiles(string $dir): array
    {
        $out = [];
        foreach (File::allFiles($dir) as $f) {
            $relative = str_replace('\\', '/', $f->getRelativePathname());
            $folder = $this->brandFolder($relative);
            if ($folder === null) {
                continue;
            }
            $out[] = [$f->getPathname(), $this->brandTitle($f->getPathname()), $folder];
        }
        // Stable order so the first of two identical files always wins.
        $rank = static fn (string $path): string => (str_contains($path, '/favicon/') ? '0' : '1').$path;
        usort($out, static fn (array $a, array $b): int => strcmp($rank($a[0]), $rank($b[0])));

        return $out;
    }

    private function brandFolder(string $relative): ?string
    {
        $top = explode('/', $relative)[0];
        $name = basename($relative);

        return match ($top) {
            'favicon' => 'Favicons',
            'desktop_icons' => 'Desktop & tray icons',
            'social_and_banners' => 'Social & banners',
            'letterhead_and_stationery' => 'Stationery & letterhead',
            'email_signatures' => 'Email signatures',
            'brand_profile' => 'Guidelines',
            'extras' => 'Marks & app icons',
            'svg', 'logos' => $this->logoFolder($name),
            default => null,
        };
    }

    private function logoFolder(string $name): string
    {
        if (str_contains($name, '_mark_') || str_contains($name, 'app_icon')) {
            return 'Marks & app icons';
        }

        return preg_match('/inverse|monochrome/', $name) === 1 ? 'Logos/Monochrome & inverse' : 'Logos/Colour';
    }

    /** "elcomware_logo_horizontal_color_dark_text.svg" => "Elcomware Logo Horizontal Color Dark Text (SVG)" */
    private function brandTitle(string $path): string
    {
        if (basename($path) === 'echo.svg') {
            return 'Elcomware Echo Symbol';
        }
        $stem = pathinfo($path, PATHINFO_FILENAME);
        $ext = strtoupper(pathinfo($path, PATHINFO_EXTENSION));
        $stem = str_replace(['@2x', '_hw_sw'], ['2x', ''], $stem);

        return preg_replace('/(\d+)X(\d+)/', '$1x$2', Str::headline($stem)).($ext !== '' ? ' ('.$ext.')' : '');
    }
}
