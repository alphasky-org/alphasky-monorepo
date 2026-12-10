<?php

namespace Alphasky\Base\Supports\WebsiteDesign;

use Alphasky\ACL\Models\Role;
use Alphasky\ACL\Models\User;
use Alphasky\Backup\Supports\Backup;
use Alphasky\Blog\Models\Post;
use Alphasky\Media\Models\MediaFile;
use Alphasky\Media\Models\MediaFolder;
use Alphasky\Menu\Models\Menu;
use Alphasky\Menu\Models\MenuNode;
use Alphasky\Page\Models\Page;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class SiteInspection
{
    public static function subjects(): array
    {
        $subjects = ['storage', 'content', 'plugins', 'users'];
        if (class_exists(Menu::class) && class_exists(MenuNode::class)) {
            $subjects[] = 'navigation';
        }
        if (class_exists(MediaFile::class) && class_exists(MediaFolder::class)) {
            $subjects[] = 'media';
        }
        if (is_plugin_active('backup') && class_exists(Backup::class)) {
            $subjects[] = 'backups';
        }

        return $subjects;
    }

    public static function permissions(string $subject): array
    {
        return match ($subject) {
            'storage' => ['superuser'],
            'content' => is_plugin_active('blog') ? ['pages.index', 'posts.index'] : ['pages.index'],
            'plugins' => ['plugins.index'],
            'users' => ['users.index', 'roles.index'],
            'navigation' => ['menus.index'],
            'media' => ['media.index'],
            'backups' => ['backups.index'],
            default => throw new RuntimeException('unsupported_inspection_subject'),
        };
    }

    public function measure(string $subject, ?User $actor = null): array
    {
        if (!in_array($subject, self::subjects(), true)) {
            throw new RuntimeException('unsupported_inspection_subject');
        }

        $metrics = match ($subject) {
            'storage' => $this->fileUsage(base_path()),
            'content' => is_plugin_active('blog')
                ? ['pages' => Page::count(), 'posts' => Post::count()]
                : ['pages' => Page::count()],
            'plugins' => ['installed' => count(get_installed_plugins()), 'active' => count(get_active_plugins())],
            'backups' => $this->backups(),
            'navigation' => ['menus'=>Menu::count(), 'menu_items'=>MenuNode::count()],
            'users' => $this->users($actor),
            'media' => $this->media($actor),
        };

        return ['subject' => $subject, 'metrics' => $metrics, 'measured_at' => now()->toIso8601String()];
    }

    /** Logical size of regular files. Ignore links, including links into shared hosting directories. */
    public function fileUsage(string $root, int $maxEntries = 1000000, int $maxSeconds = 20): array
    {
        $bytes = 0;
        $count = 0;
        $visited = 0;
        $deadline = hrtime(true) + $maxSeconds * 1000000000;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($files as $file) {
            if (++$visited > $maxEntries || hrtime(true) >= $deadline) {
                throw new RuntimeException('site_storage_measurement_limit');
            }
            if ($file->isLink() || !$file->isFile()) {
                continue;
            }

            $size = $file->getSize();
            if (!is_int($size)) {
                throw new RuntimeException('site_storage_measurement_incomplete');
            }
            $bytes += $size;
            ++$count;
        }

        return ['file_bytes' => $bytes, 'file_count' => $count];
    }

    private function users(?User $actor): array
    {
        $users = User::query();
        $assistant = config('core.base.general.copilot.user_id');
        if ($actor && !$actor->isSuperUser()) {
            $users->where('super_user', false);
        } elseif ($assistant && (!$actor || (string) $assistant !== (string) $actor->getKey())) {
            $users->whereKeyNot($assistant);
        }

        return ['users' => $users->count(), 'roles' => Role::count()];
    }

    private function media(?User $actor): array
    {
        $files = MediaFile::query();
        $folders = MediaFolder::query();
        if ($actor && !$actor->isSuperUser() && setting('user_can_only_view_own_media', false)) {
            $files->where('user_id', $actor->getKey());
            $folders->where('user_id', $actor->getKey());
        }
        $totals = $files->selectRaw('COUNT(*) AS files, COALESCE(SUM(size), 0) AS bytes')->first();

        return ['files' => (int) $totals->files, 'folders' => $folders->count(), 'file_bytes' => (int) $totals->bytes];
    }

    private function backups(): array
    {
        $backup = app(Backup::class);
        $completed = 0;
        foreach (array_keys($backup->getBackupList()) as $key) {
            if (is_string($key) && preg_match('/^\d{4}(?:-\d{2}){5}$/D', $key) && $backup->isDatabaseBackupAvailable($key)) {
                ++$completed;
            }
        }

        return ['completed_backups' => $completed];
    }
}
