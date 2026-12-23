<?php

namespace App\Services\Tayon;

/**
 * A user's Tayon media library. The token is the user's
 * Tayon Integration Key; it maps to the account (root) that owns the library.
 *
 * Item shape: [uid, title, ext, mime, bytes, width?, height?, folder: ?[uid, title], url, thumb_url?, created_at]
 */
interface TayonMedia
{
    /** @return array{account: array{name: string}, can_read: bool, can_upload: bool, max_upload_bytes: int, allowed_ext: string[]} */
    public function me(string $token): array;

    /** @return array<int, array{uid: string, title: string, count: int}> */
    public function folders(string $token): array;

    /** Idempotent: returns the existing folder when the title is taken. */
    public function createFolder(string $token, string $title): array;

    /** @return array{items: array<int, array>, meta: array{page: int, per_page: int, total: int, last_page: int}} */
    public function media(string $token, ?string $folderUid, string $search, int $page, int $perPage = 24): array;

    /** Download the original file of an item to $dest (refuses files over $maxBytes). Returns the item. */
    public function download(string $token, string $uid, string $dest, int $maxBytes): array;

    /** Upload a file into a folder (by uid, or by title: created when missing). Returns the new item. */
    public function upload(string $token, string $path, string $filename, ?string $folderUid, ?string $folderTitle, ?string $title = null): array;
}
