<?php

require_once __DIR__ . '/SessionService.php';
require_once __DIR__ . '/Storage.php';

/**
 * Accès à l'administration : mot de passe haché, essais limités, jeton anti-CSRF.
 *
 * Le mot de passe se définit en écrivant `"adminPassword": "..."` dans
 * config/settings.json. Il est haché et effacé du fichier à la première visite.
 * La même manipulation sert à le réinitialiser s'il est perdu.
 */
class AdminAuth {
    const MIN_LENGTH = 8;
    const MAX_FAILURES = 10;
    const WINDOW = 900; // 15 minutes

    private static $attemptsFile = __DIR__ . '/../../config/login_attempts.json';

    /** Réglages globaux, après hachage d'un éventuel mot de passe écrit en clair. */
    public static function loadSettings() {
        $settings = Storage::getGlobalSettings() ?: [];
        $plain = $settings['adminPassword'] ?? null;
        if (is_string($plain) && $plain !== '') {
            $settings['adminPasswordHash'] = password_hash($plain, PASSWORD_DEFAULT);
            unset($settings['adminPassword']);
            if (!Storage::saveGlobalSettings($settings)) {
                error_log('HelloBoard : config/settings.json non modifiable, mot de passe admin laissé en clair.');
            }
        }
        return $settings;
    }

    public static function hasPassword(array $settings) {
        return !empty($settings['adminPasswordHash']);
    }

    public static function isAuthenticated(array $settings) {
        return self::hasPassword($settings)
            && ($_SESSION['authenticated'] ?? false) === true
            && !empty($_SESSION['admin_since'])
            && hash_equals(self::passwordStamp($settings), (string)$_SESSION['admin_since']);
    }

    /**
     * Tente une connexion. Renvoie null si elle réussit, sinon le message à afficher.
     */
    public static function login(array $settings, $password, $remember = false) {
        $error = self::checkPassword($settings, $password);
        if ($error !== null) return $error;

        SessionService::renew($remember);
        $_SESSION['authenticated'] = true;
        $_SESSION['admin_since'] = self::passwordStamp($settings);
        return null;
    }

    /** Change le mot de passe. Renvoie null si c'est fait, sinon le message à afficher. */
    public static function changePassword(array $settings, $current, $new, $confirm) {
        if (!is_string($new) || mb_strlen($new) < self::MIN_LENGTH) {
            return 'Le nouveau mot de passe doit faire au moins ' . self::MIN_LENGTH . ' caractères.';
        }
        if ($new !== $confirm) return 'Les deux saisies du nouveau mot de passe sont différentes.';
        $error = self::checkPassword($settings, $current);
        if ($error !== null) return $error;

        $settings['adminPasswordHash'] = password_hash($new, PASSWORD_DEFAULT);
        if (!Storage::saveGlobalSettings($settings)) return 'Écriture impossible dans config/settings.json.';

        // Les autres sessions ouvertes tombent, celle-ci continue.
        SessionService::renew(false);
        $_SESSION['authenticated'] = true;
        $_SESSION['admin_since'] = self::passwordStamp($settings);
        return null;
    }

    // --- Jeton anti-CSRF ---

    public static function csrfToken() {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }

    public static function csrfField() {
        return '<input type="hidden" name="csrf" value="' . self::csrfToken() . '">';
    }

    /** À placer dans le <head> des pages d'administration : le script ajoute le jeton aux envois. */
    public static function headTags() {
        return '<meta name="csrf-token" content="' . self::csrfToken() . '">' . "\n"
            . '    <script src="assets/js/admin-post.js"></script>';
    }

    public static function isValidPost() {
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf'] ?? '');
        return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'
            && !empty($_SESSION['csrf'])
            && is_string($sent)
            && hash_equals($_SESSION['csrf'], $sent);
    }

    // --- Interne ---

    private static function checkPassword(array $settings, $password) {
        if (!self::hasPassword($settings)) return "Aucun mot de passe n'est défini.";

        $ip = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'inconnue');
        // L'essai est compté avant la vérification : des requêtes simultanées
        // ne peuvent pas dépasser la limite.
        $wait = self::countAttempt($ip);
        if ($wait > 0) {
            return 'Trop d\'essais. Réessayez dans ' . (int)ceil($wait / 60) . ' min.';
        }
        if (!is_string($password) || !password_verify($password, $settings['adminPasswordHash'])) {
            return 'Mot de passe incorrect';
        }
        self::updateAttempts(function (array $all) use ($ip) { unset($all[$ip]); return $all; });
        return null;
    }

    /** Enregistre un essai. Renvoie 0 s'il est permis, sinon le nombre de secondes à attendre. */
    private static function countAttempt($ip) {
        $wait = 0;
        self::updateAttempts(function (array $all) use ($ip, &$wait) {
            $now = time();
            $entry = $all[$ip] ?? ['count' => 0, 'since' => $now];
            if ($entry['count'] >= self::MAX_FAILURES) {
                $wait = max(1, $entry['since'] + self::WINDOW - $now);
                return $all;
            }
            $all[$ip] = ['count' => $entry['count'] + 1, 'since' => $entry['since']];
            return $all;
        });
        return $wait;
    }

    private static function updateAttempts(callable $change) {
        $fp = fopen(self::$attemptsFile, 'c+');
        if (!$fp || !flock($fp, LOCK_EX)) {
            throw new RuntimeException('config/login_attempts.json non modifiable : connexion refusée.');
        }
        $all = json_decode((string)stream_get_contents($fp), true) ?: [];
        $limit = time() - self::WINDOW;
        $all = array_filter($all, function ($e) use ($limit) { return ($e['since'] ?? 0) > $limit; });
        $all = $change($all);
        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, json_encode($all, JSON_FORCE_OBJECT));
        fflush($fp);
        flock($fp, LOCK_UN);
        fclose($fp);
    }

    /** Empreinte du mot de passe en vigueur : la changer ferme les sessions déjà ouvertes. */
    private static function passwordStamp(array $settings) {
        return hash('sha256', 'session|' . ($settings['adminPasswordHash'] ?? ''));
    }
}
