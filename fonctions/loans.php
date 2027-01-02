<?php
// Charger les données de prêt
function load_loans(): array {
    $db   = get_db();
    $rows = $db->query("SELECT * FROM loans ORDER BY id")->fetchAll();
    $result = [];
    foreach ($rows as $r) {
        $result[] = [
            'series_id'     => $r['series_id'],
            'volume_number' => (int)$r['volume_number'],
            'borrower_name' => $r['borrower_name'],
            'loan_date'     => $r['loan_date'],
        ];
    }
    return $result;
}

// Sauvegarder les données de prêt (remplacement complet)
function save_loans(array $loans): void {
    $db = get_db();
    $db->beginTransaction();
    try {
        $db->exec("DELETE FROM loans");
        $stmt = $db->prepare("
            INSERT INTO loans (series_id, volume_number, borrower_name, loan_date)
            VALUES (?, ?, ?, ?)
        ");
        foreach ($loans as $l) {
            $stmt->execute([
                $l['series_id'],
                (int)$l['volume_number'],
                $l['borrower_name'],
                $l['loan_date'],
            ]);
        }
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
}

// Ajouter un prêt (un seul tome)
function add_loan(array $data, string $series_id, int $volume_number, string $borrower_name): array {
    $series = find_series_by_id($data, $series_id);
    if (!$series) {
        return [
            'success' => false,
            'error'   => 'series_not_found',
            'message' => "La série sélectionnée n'existe pas dans votre base. Veuillez vérifier votre sélection.",
        ];
    }

    if (!is_volume_owned($data, $series_id, $volume_number)) {
        return [
            'success' => false,
            'error'   => 'volume_not_owned',
            'message' => "Vous ne possédez pas le tome $volume_number de cette série.",
        ];
    }

    $db = get_db();
    $existing = $db->prepare("SELECT id FROM loans WHERE series_id = ? AND volume_number = ?");
    $existing->execute([$series_id, $volume_number]);
    if ($existing->fetch()) {
        return [
            'success' => false,
            'error'   => 'volume_already_loaned',
            'message' => "Le tome $volume_number est déjà en prêt.",
        ];
    }

    $db->prepare("
        INSERT INTO loans (series_id, volume_number, borrower_name, loan_date)
        VALUES (?, ?, ?, ?)
    ")->execute([$series_id, $volume_number, $borrower_name, date('Y-m-d H:i:s')]);

    return ['success' => true];
}

// Ajouter un prêt (plusieurs tomes)
function add_multiple_loans(array $data, string $series_id, int $start_volume, int $end_volume, string $borrower_name): array {
    $series = find_series_by_id($data, $series_id);
    if (!$series) {
        return ['success' => false, 'error' => 'series_not_found', 'message' => "La série sélectionnée n'existe pas dans votre base. Veuillez vérifier votre sélection."];
    }

    $ownership_check = are_volumes_owned($data, $series_id, $start_volume, $end_volume);
    if (!$ownership_check['owned']) {
        return ['success' => false, 'error' => 'volumes_not_owned', 'message' => 'Vous ne possédez pas tous les tomes sélectionnés. Tomes manquants : ' . implode(', ', $ownership_check['missing_volumes']), 'missing_volumes' => $ownership_check['missing_volumes']];
    }

    $db = get_db();
    $already_loaned = [];
    for ($i = $start_volume; $i <= $end_volume; $i++) {
        $stmt = $db->prepare("SELECT id FROM loans WHERE series_id = ? AND volume_number = ?");
        $stmt->execute([$series_id, $i]);
        if ($stmt->fetch()) {
            $already_loaned[] = $i;
        }
    }

    if (!empty($already_loaned)) {
        return [
            'success'        => false,
            'error'          => 'volumes_already_loaned',
            'message'        => 'Les tomes ' . implode(', ', $already_loaned) . ' sont déjà en prêt.',
            'already_loaned' => $already_loaned,
        ];
    }

    $stmt = $db->prepare("
        INSERT INTO loans (series_id, volume_number, borrower_name, loan_date)
        VALUES (?, ?, ?, ?)
    ");
    $loan_date = date('Y-m-d H:i:s');
    for ($i = $start_volume; $i <= $end_volume; $i++) {
        $stmt->execute([$series_id, $i, $borrower_name, $loan_date]);
    }

    return ['success' => true];
}

// Supprimer un prêt
function remove_loan(string $series_id, int $volume_number): bool {
    $db   = get_db();
    $stmt = $db->prepare("DELETE FROM loans WHERE series_id = ? AND volume_number = ?");
    $stmt->execute([$series_id, $volume_number]);
    return $stmt->rowCount() > 0;
}

// Supprimer tous les prêts d'une série
function remove_all_loans(string $series_id): bool {
    $db = get_db();
    $db->prepare("DELETE FROM loans WHERE series_id = ?")->execute([$series_id]);
    return true;
}

// Vérifier si un tome est possédé
function is_volume_owned(array $data, string $series_id, int $volume_number): bool {
    $series = find_series_by_id($data, $series_id);
    if (!$series) return false;
    foreach ($series['data']['volumes'] as $volume) {
        if ((int)$volume['number'] === $volume_number) return true;
    }
    return false;
}

// Vérifier si plusieurs tomes sont possédés
function are_volumes_owned(array $data, string $series_id, int $start_volume, int $end_volume): array {
    $series = find_series_by_id($data, $series_id);
    if (!$series) return ['owned' => false, 'error' => 'series_not_found'];

    $missing_volumes = [];
    for ($i = $start_volume; $i <= $end_volume; $i++) {
        if (!is_volume_owned($data, $series_id, $i)) {
            $missing_volumes[] = $i;
        }
    }

    return empty($missing_volumes)
        ? ['owned' => true]
        : ['owned' => false, 'missing_volumes' => $missing_volumes];
}

// Récupérer les prêts par série (y compris les séries supprimées)
function get_loans_by_series(array $data): array {
    $loans  = load_loans();
    $result = [];

    $loans_by_series = [];
    foreach ($loans as $loan) {
        $sid = $loan['series_id'];
        $loans_by_series[$sid][] = $loan;
    }

    foreach ($loans_by_series as $series_id => $series_loans) {
        $series = find_series_by_id($data, $series_id);
        $series_payload = $series ? $series['data'] : null;
        // Auteur/éditeur dérivés pour le front (assets/js/admin/loans.js, qui
        // lit encore series.author) : la série n'a plus ces deux clés depuis
        // la migration « Personnalités » (remplacées par `contributors`) —
        // même correction que includes/mangaupdates.php, get_incomplete_series().
        if ($series_payload !== null && function_exists('series_contributors_names_text')) {
            $series_payload['author'] = series_contributors_names_text($series_payload, 'auteur');
        }
        $result[] = [
            'series'        => $series_payload,
            'loans'         => $series_loans,
            'series_exists' => $series !== null,
        ];
    }

    return $result;
}

// ────────────────────────────────────────────────────────────────────────────
// Prêts d'éditions physiques (animés)
//
// Un animé ne se prête pas par épisode mais par édition (coffret DVD,
// Blu-ray…) : chaque prêt vise une ligne précise de series_editions.
// ────────────────────────────────────────────────────────────────────────────

function load_edition_loans(): array {
    $rows = get_db()->query("SELECT * FROM edition_loans ORDER BY id")->fetchAll();
    return array_map(fn($r) => [
        'id'            => (int)$r['id'],
        'series_id'     => $r['series_id'],
        'edition_id'    => (int)$r['edition_id'],
        'edition_label' => $r['edition_label'],
        'borrower_name' => $r['borrower_name'],
        'loan_date'     => $r['loan_date'],
    ], $rows);
}

// Éditions d'une série avec leur identifiant et leur emprunteur ('' si l'édition
// est disponible).
function series_editions_detail(array $series): array {
    if (empty($series['editions'])) return [];

    $stmt = get_db()->prepare("SELECT edition_id, borrower_name FROM edition_loans WHERE series_id = ?");
    $stmt->execute([$series['id']]);
    $borrowers = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    return array_map(fn($e) => [
        'id'       => (int)($e['id'] ?? 0),
        'comment'  => (string)($e['comment'] ?? ''),
        'borrower' => (string)($borrowers[(int)($e['id'] ?? 0)] ?? ''),
    ], array_values($series['editions']));
}

function add_edition_loan(array $data, string $series_id, int $edition_id, string $borrower_name): array {
    $series = find_series_by_id($data, $series_id);
    if (!$series) {
        return ['success' => false, 'message' => "La série sélectionnée n'existe pas dans votre base. Veuillez vérifier votre sélection."];
    }

    foreach (series_editions_detail($series['data']) as $edition) {
        if ($edition['id'] !== $edition_id) continue;
        if ($edition['borrower'] !== '') {
            return ['success' => false, 'message' => "L'édition « {$edition['comment']} » est déjà prêtée à {$edition['borrower']}."];
        }
        get_db()->prepare("
            INSERT INTO edition_loans (series_id, edition_id, edition_label, borrower_name, loan_date)
            VALUES (?, ?, ?, ?, ?)
        ")->execute([$series_id, $edition_id, $edition['comment'], $borrower_name, date('Y-m-d H:i:s')]);
        return ['success' => true];
    }

    return ['success' => false, 'message' => "Vous ne possédez pas cette édition."];
}

function remove_edition_loan(int $edition_id): bool {
    $stmt = get_db()->prepare("DELETE FROM edition_loans WHERE edition_id = ?");
    $stmt->execute([$edition_id]);
    return $stmt->rowCount() > 0;
}

function remove_all_edition_loans(string $series_id): bool {
    get_db()->prepare("DELETE FROM edition_loans WHERE series_id = ?")->execute([$series_id]);
    return true;
}

// Prêts d'éditions regroupés par série, au même format que
// get_loans_by_series() (y compris les séries supprimées).
function get_edition_loans_by_series(array $data): array {
    $by_series = [];
    foreach (load_edition_loans() as $loan) {
        $by_series[$loan['series_id']][] = $loan;
    }

    $result = [];
    foreach ($by_series as $series_id => $loans) {
        $series = find_series_by_id($data, (string)$series_id);
        if ($series) {
            // Libellé courant : l'édition a pu être renommée depuis le prêt.
            $labels = array_column($series['data']['editions'] ?? [], 'comment', 'id');
            foreach ($loans as &$loan) {
                $loan['edition_label'] = $labels[$loan['edition_id']] ?? $loan['edition_label'];
            }
            unset($loan);
        }
        $result[] = [
            'series'        => $series ? [
                'name'   => $series['data']['name'],
                'author' => series_studios_text($series['data']),
            ] : null,
            'loans'         => $loans,
            'series_exists' => (bool)$series,
        ];
    }
    return $result;
}
