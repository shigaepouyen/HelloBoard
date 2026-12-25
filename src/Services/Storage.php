<?php

require_once __DIR__ . '/LiveStore.php';

class Storage {
    // Chemins relatifs depuis src/Services/ vers config/
    private static $configPath = __DIR__ . '/../../config/settings.json';
    private static $campaignsPath = __DIR__ . '/../../config/campaigns/';
    private static $mailingPath = __DIR__ . '/../../config/mailing/';
    private static $attachmentsPath = __DIR__ . '/../../config/mailing/attachments/';

    public static function saveGlobalSettings($settings) {
        $dir = dirname(self::$configPath);
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        // Écriture à côté puis remplacement : jamais de réglages à moitié écrits
        $json = json_encode($settings, JSON_PRETTY_PRINT);
        if ($json === false) return false;
        $tmp = self::$configPath . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmp, $json) === false) return false;
        $mode = @fileperms(self::$configPath);
        if ($mode) @chmod($tmp, $mode & 0777);
        if (@rename($tmp, self::$configPath)) return true;
        @unlink($tmp);
        return false;
    }

    public static function getGlobalSettings() {
        if (!file_exists(self::$configPath)) return array();
        $content = file_get_contents(self::$configPath);
        return $content ? json_decode($content, true) : array();
    }

    public static function saveCampaign($slug, $data) {
        if (!is_dir(self::$campaignsPath)) mkdir(self::$campaignsPath, 0755, true);
        $filename = self::$campaignsPath . basename($slug) . '.json';
        return file_put_contents($filename, json_encode($data, JSON_PRETTY_PRINT));
    }

    public static function getCampaign($slug) {
        $filename = self::$campaignsPath . basename($slug) . '.json';
        if (!file_exists($filename)) return null;
        $content = file_get_contents($filename);
        return $content ? json_decode($content, true) : null;
    }

    public static function listCampaigns() {
        if (!is_dir(self::$campaignsPath)) return array();
        $files = glob(self::$campaignsPath . '*.json');
        $campaigns = array();
        if ($files) {
            foreach ($files as $file) {
                $content = file_get_contents($file);
                if ($content) {
                    $campaigns[] = json_decode($content, true);
                }
            }
        }
        return $campaigns;
    }

    // --- NOUVEAU : SUPPRESSION ---
    public static function deleteCampaign($slug) {
        $filename = self::$campaignsPath . basename($slug) . '.json';
        if (file_exists($filename)) {
            LiveStore::deleteCheckins($slug);
            $mailingFile = self::$mailingPath . basename($slug) . '.json';
            if (file_exists($mailingFile)) unlink($mailingFile);

            $attachDir = self::$attachmentsPath . basename($slug) . '/';
            if (is_dir($attachDir)) {
                $files = glob($attachDir . '*');
                foreach($files as $f) if(is_file($f)) unlink($f);
                rmdir($attachDir);
            }

            return unlink($filename);
        }
        return false;
    }

    /** Applique des pointages {id: 1 = présent, 0 = retiré} et renvoie la liste à jour. */
    public static function applyCheckins($slug, array $changes) {
        return LiveStore::applyCheckins($slug, $changes);
    }

    public static function getCheckins($slug) {
        return LiveStore::getCheckins($slug);
    }

    public static function saveMailingHistory($slug, $history) {
        if (!is_dir(self::$mailingPath)) mkdir(self::$mailingPath, 0755, true);
        $filename = self::$mailingPath . basename($slug) . '.json';
        $fp = fopen($filename, "c");
        if (flock($fp, LOCK_EX)) {
            ftruncate($fp, 0);
            fwrite($fp, json_encode($history, JSON_PRETTY_PRINT));
            fflush($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
    }

    public static function getMailingHistory($slug) {
        $filename = self::$mailingPath . basename($slug) . '.json';
        if (!file_exists($filename)) return array();
        $fp = fopen($filename, "r");
        $content = "";
        if (flock($fp, LOCK_SH)) {
            $content = stream_get_contents($fp);
            flock($fp, LOCK_UN);
        }
        fclose($fp);
        return $content ? json_decode($content, true) : array();
    }

    public static function saveMailingAttachment($slug, $file) {
        $dir = self::$attachmentsPath . basename($slug) . '/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $target = $dir . basename($file['name']);
        return move_uploaded_file($file['tmp_name'], $target);
    }

    public static function listMailingAttachments($slug) {
        $dir = self::$attachmentsPath . basename($slug) . '/';
        if (!is_dir($dir)) return [];
        $files = glob($dir . '*');
        $result = [];
        foreach($files as $f) {
            if (is_file($f)) {
                $result[] = [
                    'name' => basename($f),
                    'path' => $f,
                    'size' => filesize($f)
                ];
            }
        }
        return $result;
    }

    public static function deleteMailingAttachment($slug, $filename) {
        $file = self::$attachmentsPath . basename($slug) . '/' . basename($filename);
        if (file_exists($file)) return unlink($file);
        return false;
    }

    public static function saveCustomLogo($file) {
        $dir = __DIR__ . '/../../public/assets/img/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'svg'];

        if (!in_array($ext, $allowed)) {
            return false;
        }

        $target = $dir . 'custom_logo.' . $ext;

        if (move_uploaded_file($file['tmp_name'], $target)) {
            // Remove other existing custom logos only after success
            foreach (glob($dir . 'custom_logo.*') as $existing) {
                if (realpath($existing) !== realpath($target)) {
                    unlink($existing);
                }
            }
            return 'assets/img/custom_logo.' . $ext;
        }
        return false;
    }

    // --- Conservation (RGPD) ---

    /** Slugs ayant des données de pointage ou d'historique d'envoi. */
    public static function listSlugsWithPersonalData() {
        $slugs = LiveStore::checkinSlugs();
        foreach (glob(self::$mailingPath . '*.json') ?: [] as $f) $slugs[] = basename($f, '.json');
        return array_values(array_unique($slugs));
    }

    /** Dernière activité connue (timestamp) sur les pointages et l'historique d'envoi d'une campagne. */
    public static function lastPersonalDataActivity($slug) {
        $last = LiveStore::lastCheckinActivity($slug);
        foreach (self::getMailingHistory($slug) as $h) {
            if (!empty($h['sent_at'])) $last = max($last, (int)strtotime($h['sent_at']));
            foreach ($h['attempts'] ?? [] as $a) {
                if (!empty($a['date'])) $last = max($last, (int)strtotime($a['date']));
            }
        }
        return $last;
    }

    /** Supprime les pointages et l'historique d'envoi d'une campagne. Renvoie le nombre d'éléments supprimés (0 à 2). */
    public static function deletePersonalData($slug) {
        $deleted = LiveStore::deleteCheckins($slug) ? 1 : 0;
        $f = self::$mailingPath . basename($slug) . '.json';
        if (is_file($f) && unlink($f)) $deleted++;
        return $deleted;
    }

    /** Retire les dates d'ouverture héritées de l'ancien pixel de suivi. Renvoie le nombre d'entrées nettoyées. */
    public static function stripLegacyReadTracking($slug) {
        $history = self::getMailingHistory($slug);
        $cleaned = 0;
        foreach ($history as $email => $h) {
            if (array_key_exists('read_at', $h)) {
                unset($history[$email]['read_at']);
                $cleaned++;
            }
        }
        if ($cleaned) self::saveMailingHistory($slug, $history);
        return $cleaned;
    }
}
