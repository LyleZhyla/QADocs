<?php

declare(strict_types=1);

function user(): ?array
{
    static $cached = false;
    if ($cached !== false) {
        return $cached;
    }

    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id === 0) {
        return $cached = null;
    }

    $stmt = db()->prepare('SELECT id, name, email, role, office, avatar_color, is_active FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    $found = $stmt->fetch();

    if (!$found || !(bool) $found['is_active']) {
        unset($_SESSION['user_id']);
        return $cached = null;
    }

    return $cached = $found;
}

function logged_in(): bool
{
    return user() !== null;
}

function require_auth(): void
{
    if (!logged_in()) {
        redirect(page_url('login'));
    }
}

function has_role(string ...$roles): bool
{
    $current = user();
    return $current !== null && in_array($current['role'], $roles, true);
}

function require_role(string ...$roles): void
{
    require_auth();
    if (!has_role(...$roles)) {
        http_response_code(403);
        require dirname(__DIR__) . '/views/errors/403.php';
        exit;
    }
}

