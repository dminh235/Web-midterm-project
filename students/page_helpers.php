<?php
declare(strict_types=1);

function buildStudentsPageUrl(string $method, array $filters, array $overrides = []): string
{
    $merged = array_merge([
        'method'    => $method,
        'search'    => $filters['search'] ?? '',
        'major_id'  => $filters['major_id'] ?? '',
        'class_id'  => $filters['class_id'] ?? '',
        'sort'      => $filters['sort'] ?? 'student_id',
        'order'     => $filters['order'] ?? 'asc',
        'page'      => $filters['page'] ?? 1,
        'page_size' => $filters['page_size'] ?? 20,
    ], $overrides);

    $clean = [];
    foreach ($merged as $key => $val) {
        if ($val === null || $val === '') {
            continue;
        }
        if ($key === 'sort' && $val === 'student_id') {
            continue;
        }
        if ($key === 'order' && $val === 'asc') {
            continue;
        }
        if ($key === 'page' && (int) $val === 1) {
            continue;
        }
        if ($key === 'page_size' && (int) $val === 20) {
            continue;
        }
        $clean[$key] = $val;
    }

    $qs = http_build_query($clean);
    return url('/students/index.php') . ($qs !== '' ? '?' . $qs : '');
}

