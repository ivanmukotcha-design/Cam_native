<?php
// ================================================================
// includes/parrainage_service.php
// Logique métier du parrainage, gains et cycles
// ================================================================

/**
 * Enregistre un nouveau membre avec génération automatique du username.
 * Gère aussi l'adhésion, le parrainage et le calcul du gain.
 *
 * @param array $data [nom, post_nom, prenom, email, telephone, adresse, password, parrain_id, type_parrainage]
 * @return array [success:bool, message:string, membre_id:int|null]
 */
function enregistrer_membre(array $data): array {
    $pdo = db();

    // Récupérer les configs
    $cotisation  = (float)config_val('cotisation_fixe', 5000);
    $maxFilleuls = (int)config_val('max_filleuls_par_cycle', 15);
    $pourcentage = (float)config_val('pourcentage_gain_parrain', 20);

    // Vérifier parrain si renseigné
    $parrain = null;
    if (!empty($data['parrain_id'])) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'membre' AND statut = 'actif' AND deleted_at IS NULL");
        $stmt->execute([$data['parrain_id']]);
        $parrain = $stmt->fetch();

        if (!$parrain) {
            return ['success' => false, 'message' => 'Parrain introuvable ou inactif.'];
        }

        if ($data['type_parrainage'] === 'avec_gain' && cycle_est_complet((int)$parrain['id'], (int)$parrain['cycle_actuel'])) {
            return [
                'success' => false,
                'message' => "Le cycle {$parrain['cycle_actuel']} du parrain « {$parrain['prenom']} {$parrain['nom']} » est complet ({$maxFilleuls} filleuls atteints).",
            ];
        }
    }

    // Vérifier unicité email
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$data['email']]);
    if ($stmt->fetch()) {
        return ['success' => false, 'message' => 'Cette adresse email est déjà utilisée.'];
    }

    // Générer le username
    $username = generate_username($data['prenom'], $data['nom'], $data['post_nom']);

    try {
        $pdo->beginTransaction();

        // 1. Créer le membre
        $passwordHash = password_hash($data['password'], PASSWORD_BCRYPT, ['cost' => BCRYPT_COST]);
        $stmt = $pdo->prepare("
            INSERT INTO users (nom, post_nom, prenom, username, email, telephone, adresse, password_hash, role, statut, parrain_id, cycle_actuel)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'membre', 'actif', ?, 1)
        ");
        $stmt->execute([
            strtoupper(trim($data['nom'])),
            strtoupper(trim($data['post_nom'])),
            ucfirst(mb_strtolower(trim($data['prenom']), 'UTF-8')),
            $username,
            $data['email'],
            $data['telephone'] ?? null,
            $data['adresse'] ?? null,
            $passwordHash,
            $parrain ? $parrain['id'] : null,
        ]);
        $membreId    = (int)$pdo->lastInsertId();
        $cycleParrain = $parrain ? (int)$parrain['cycle_actuel'] : 1;

        // 2. Créer l'adhésion
        $stmt = $pdo->prepare("
            INSERT INTO adhesions (membre_id, parrain_id, cycle, montant_cotisation, statut_paiement, date_adhesion, date_paiement)
            VALUES (?, ?, ?, ?, 'paye', CURDATE(), CURDATE())
        ");
        $stmt->execute([$membreId, $parrain ? $parrain['id'] : null, $cycleParrain, $cotisation]);
        $adhesionId = (int)$pdo->lastInsertId();

        // 3. Transaction comptable (cotisation)
        $stmt = $pdo->prepare("
            INSERT INTO transactions (type, categorie, montant, description, reference_externe, table_reference, effectue_par, date_transaction)
            VALUES ('entree', 'cotisation', ?, ?, ?, 'adhesions', ?, CURDATE())
        ");
        $stmt->execute([
            $cotisation,
            "Cotisation adhésion — {$data['prenom']} {$data['nom']} (@{$username})",
            $adhesionId,
            $_SESSION['user_id'] ?? null,
        ]);

        // 4. Parrainage + gain
        if ($parrain) {
            $position = nb_filleuls_cycle((int)$parrain['id'], $cycleParrain) + 1;

            $stmt = $pdo->prepare("
                INSERT INTO parrainages (parrain_id, filleul_id, cycle, type, statut, position, date_parrainage)
                VALUES (?, ?, ?, ?, 'actif', ?, NOW())
            ");
            $stmt->execute([$parrain['id'], $membreId, $cycleParrain, $data['type_parrainage'], $position]);
            $parrainageId = (int)$pdo->lastInsertId();

            if ($data['type_parrainage'] === 'avec_gain') {
                $montantGain = round($cotisation * $pourcentage / 100, 2);

                $stmt = $pdo->prepare("
                    INSERT INTO gains (membre_id, adhesion_id, parrainage_id, montant, pourcentage, cycle, statut, date_calcul)
                    VALUES (?, ?, ?, ?, ?, ?, 'en_attente', NOW())
                ");
                $stmt->execute([$parrain['id'], $adhesionId, $parrainageId, $montantGain, $pourcentage, $cycleParrain]);

                // Vérifier si le cycle est maintenant complet
                $nbFilleuls = nb_filleuls_cycle((int)$parrain['id'], $cycleParrain);
                if ($nbFilleuls >= $maxFilleuls) {
                    cloturer_cycle((int)$parrain['id'], $cycleParrain);
                }
            }
        }

        // 5. Journal
        log_action('creation_membre', 'users', $membreId, json_encode(['username' => $username, 'email' => $data['email']]));

        $pdo->commit();
        return [
            'success' => true, 
            'message' => "Membre « {$data['prenom']} {$data['nom']} » créé. Username : {$username}", 
            'membre_id' => $membreId,
            'username' => $username
        ];

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log($e->getMessage());
        return ['success' => false, 'message' => 'Erreur interne : ' . $e->getMessage()];
    }
}

/**
 * Clôture un cycle : marque les parrainages comme cycle_complete et incrémente le cycle.
 */
function cloturer_cycle(int $parrainId, int $cycle): void {
    $pdo = db();
    $pdo->prepare("
        UPDATE parrainages SET statut = 'cycle_complete'
        WHERE parrain_id = ? AND cycle = ?
    ")->execute([$parrainId, $cycle]);

    $pdo->prepare("UPDATE users SET cycle_actuel = cycle_actuel + 1 WHERE id = ?")
        ->execute([$parrainId]);

    log_action('cycle_complete', 'users', $parrainId, json_encode(['cycle_cloture' => $cycle]));
}

/**
 * Valide ou paie une liste de gains (action admin).
 *
 * @param array  $gainIds  IDs des gains à traiter
 * @param string $action   'valider' ou 'payer'
 * @param int    $adminId
 * @return int Nombre de gains traités
 */
function traiter_gains(array $gainIds, string $action, int $adminId): int {
    if (empty($gainIds)) return 0;

    $pdo       = db();
    $placeholders = implode(',', array_fill(0, count($gainIds), '?'));
    $count     = 0;

    if ($action === 'valider') {
        $stmt = $pdo->prepare("
            UPDATE gains SET statut = 'valide', valide_par = ?, date_validation = NOW()
            WHERE id IN ({$placeholders}) AND statut = 'en_attente'
        ");
        $stmt->execute(array_merge([$adminId], $gainIds));
        $count = $stmt->rowCount();

    } elseif ($action === 'payer') {
        $pdo->beginTransaction();
        try {
            // Récupérer les gains à payer
            $stmt = $pdo->prepare("
                SELECT g.*, u.prenom, u.nom, u.username
                FROM gains g JOIN users u ON g.membre_id = u.id
                WHERE g.id IN ({$placeholders}) AND g.statut IN ('en_attente','valide')
            ");
            $stmt->execute($gainIds);
            $gains = $stmt->fetchAll();

            foreach ($gains as $g) {
                $pdo->prepare("
                    UPDATE gains SET statut = 'paye', valide_par = ?, date_validation = NOW(), date_paiement = NOW()
                    WHERE id = ?
                ")->execute([$adminId, $g['id']]);

                // Transaction comptable
                $pdo->prepare("
                    INSERT INTO transactions (type, categorie, montant, description, reference_externe, table_reference, effectue_par, date_transaction)
                    VALUES ('sortie', 'gain_parrain', ?, ?, ?, 'gains', ?, CURDATE())
                ")->execute([
                    $g['montant'],
                    "Paiement gain parrain — {$g['prenom']} {$g['nom']} (@{$g['username']}) — Cycle {$g['cycle']}",
                    $g['id'],
                    $adminId,
                ]);
                $count++;
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    return $count;
}
