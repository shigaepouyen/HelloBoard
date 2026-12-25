<?php

/**
 * Données écrites par plusieurs appareils à la fois : pointages et essais de connexion.
 *
 * Elles sont en SQLite et non en JSON, car le verrou de fichier flock() ne bloque pas
 * deux requêtes simultanées sur l'hébergement OVH : l'une pouvait effacer l'autre.
 */
class LiveStore {
    private static $dbPath = __DIR__ . '/../../config/live.db';
    private static $oldCheckinsPath = __DIR__ . '/../../config/checkins/';
    private static $db = null;

    private static function db() {
        if (self::$db) return self::$db;
        $db = new PDO('sqlite:' . self::$dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec('PRAGMA busy_timeout = 10000');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 1) {
            $db->exec('CREATE TABLE IF NOT EXISTS checkins (
                campaign TEXT NOT NULL, participant TEXT NOT NULL, PRIMARY KEY (campaign, participant))');
            $db->exec('CREATE TABLE IF NOT EXISTS checkin_campaigns (
                campaign TEXT PRIMARY KEY, last_activity INTEGER NOT NULL)');
            $db->exec('CREATE TABLE IF NOT EXISTS login_attempts (
                ip TEXT PRIMARY KEY, count INTEGER NOT NULL, since INTEGER NOT NULL)');
            $db->exec('PRAGMA user_version = 1');
            @unlink(__DIR__ . '/../../config/login_attempts.json'); // ancien compteur
        }
        return self::$db = $db;
    }

    /** Lecture et écriture d'un seul tenant : les autres requêtes attendent leur tour. */
    private static function transaction(callable $work) {
        $db = self::db();
        $db->exec('BEGIN IMMEDIATE');
        try {
            $result = $work($db);
            $db->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $db->exec('ROLLBACK');
            throw $e;
        }
    }

    private static function run($sql, array $params) {
        $stmt = self::db()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    // --- Pointages ---

    public static function getCheckins($slug) {
        $slug = basename($slug);
        if (!self::isImported($slug)) {
            // Rien à reprendre : inutile d'écrire pour une simple lecture
            if (!is_file(self::$oldCheckinsPath . $slug . '.json')) return [];
            self::transaction(function () use ($slug) { self::import($slug); });
        }
        return self::readCheckins($slug);
    }

    /** Applique {id: 1 = présent, 0 = retiré} et renvoie la liste à jour. */
    public static function applyCheckins($slug, array $changes) {
        $slug = basename($slug);
        return self::transaction(function () use ($slug, $changes) {
            self::import($slug);
            foreach ($changes as $id => $present) {
                self::run($present
                    ? 'INSERT OR IGNORE INTO checkins (campaign, participant) VALUES (?, ?)'
                    : 'DELETE FROM checkins WHERE campaign = ? AND participant = ?', [$slug, (string)$id]);
            }
            self::run('UPDATE checkin_campaigns SET last_activity = ? WHERE campaign = ?', [time(), $slug]);
            return self::readCheckins($slug);
        });
    }

    /** Campagnes ayant des pointages. */
    public static function checkinSlugs() {
        $slugs = self::db()->query('SELECT DISTINCT campaign FROM checkins')->fetchAll(PDO::FETCH_COLUMN);
        foreach (glob(self::$oldCheckinsPath . '*.json') ?: [] as $f) $slugs[] = basename($f, '.json');
        return array_values(array_unique($slugs));
    }

    public static function lastCheckinActivity($slug) {
        $slug = basename($slug);
        $old = self::$oldCheckinsPath . $slug . '.json';
        return max(
            (int)self::run('SELECT last_activity FROM checkin_campaigns WHERE campaign = ?', [$slug])->fetchColumn(),
            is_file($old) ? filemtime($old) : 0
        );
    }

    /** Efface les pointages d'une campagne, ancien fichier compris. Renvoie true s'il y en avait. */
    public static function deleteCheckins($slug) {
        $slug = basename($slug);
        // L'ancien fichier d'abord : il ne doit pas pouvoir être repris ensuite
        $old = self::$oldCheckinsPath . $slug . '.json';
        $found = is_file($old) && unlink($old);
        return self::transaction(function () use ($slug, $found) {
            $count = self::run('DELETE FROM checkins WHERE campaign = ?', [$slug])->rowCount();
            self::run('DELETE FROM checkin_campaigns WHERE campaign = ?', [$slug]);
            return $found || $count > 0;
        });
    }

    private static function readCheckins($slug) {
        $ids = self::run('SELECT participant FROM checkins WHERE campaign = ?', [$slug])->fetchAll(PDO::FETCH_COLUMN);
        return array_fill_keys($ids, 1);
    }

    private static function isImported($slug) {
        return (bool)self::run('SELECT 1 FROM checkin_campaigns WHERE campaign = ?', [$slug])->fetchColumn();
    }

    /**
     * Reprend une seule fois les pointages de l'ancien fichier JSON. Le fichier reste en place
     * comme copie, jusqu'à la purge ou la suppression de la campagne.
     */
    private static function import($slug) {
        if (self::isImported($slug)) return;
        $old = self::$oldCheckinsPath . $slug . '.json';
        $last = 0;
        if (is_file($old)) {
            $content = file_get_contents($old);
            $checkins = json_decode((string)$content, true);
            if (!is_array($checkins) && trim((string)$content) !== '') {
                throw new RuntimeException("Anciens pointages illisibles : config/checkins/$slug.json");
            }
            foreach ($checkins ?: [] as $id => $present) {
                if ($present) self::run('INSERT OR IGNORE INTO checkins (campaign, participant) VALUES (?, ?)', [$slug, (string)$id]);
            }
            $last = filemtime($old);
        }
        self::run('INSERT INTO checkin_campaigns (campaign, last_activity) VALUES (?, ?)', [$slug, $last]);
    }

    // --- Essais de connexion ---

    /** Compte un essai. Renvoie 0 s'il est permis, sinon le nombre de secondes à attendre. */
    public static function countAttempt($ip, $max, $window) {
        return self::transaction(function () use ($ip, $max, $window) {
            $now = time();
            self::run('DELETE FROM login_attempts WHERE since <= ?', [$now - $window]);
            $entry = self::run('SELECT count, since FROM login_attempts WHERE ip = ?', [$ip])->fetch(PDO::FETCH_ASSOC);
            if (!$entry) {
                self::run('INSERT INTO login_attempts (ip, count, since) VALUES (?, 1, ?)', [$ip, $now]);
                return 0;
            }
            if ($entry['count'] >= $max) return max(1, $entry['since'] + $window - $now);
            self::run('UPDATE login_attempts SET count = count + 1 WHERE ip = ?', [$ip]);
            return 0;
        });
    }

    /** Oublie les essais d'une adresse, ou de toutes. */
    public static function clearAttempts($ip = null) {
        $ip === null ? self::run('DELETE FROM login_attempts', []) : self::run('DELETE FROM login_attempts WHERE ip = ?', [$ip]);
    }
}
