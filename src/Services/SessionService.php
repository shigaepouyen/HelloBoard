<?php

class SessionService {
    const LIFETIME = 30 * 24 * 60 * 60; // 30 jours

    public static function start() {
        if (session_status() === PHP_SESSION_ACTIVE) return;

        $sessionPath = __DIR__ . '/../../config/sessions';
        if (!is_dir($sessionPath)) {
            mkdir($sessionPath, 0755, true);
            file_put_contents($sessionPath . '/.htaccess', "Deny from all");
        }

        // Sessions rangées dans notre dossier, pour échapper au nettoyage de l'hébergeur
        ini_set('session.save_path', $sessionPath);
        ini_set('session.gc_maxlifetime', self::LIFETIME);
        ini_set('session.use_strict_mode', 1);
        session_set_cookie_params(self::cookieOptions());
        session_start();
    }

    /**
     * Nouvel identifiant de session, à appeler à la connexion : un identifiant connu
     * d'avance ne donne ainsi jamais accès à l'admin.
     */
    public static function renew($rememberMe = false) {
        self::start();
        session_regenerate_id(true);
        if ($rememberMe) {
            setcookie(session_name(), session_id(), ['expires' => time() + self::LIFETIME] + self::cookieOptions());
        }
    }

    public static function destroy() {
        self::start();
        session_unset();
        session_destroy();
        if (isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', ['expires' => time() - 3600] + self::cookieOptions());
        }
    }

    private static function cookieOptions() {
        $forwarded = trim(explode(',', $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')[0]);
        $https = strtolower($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTPS'] ?? '') === '1' || $forwarded === 'https';
        return ['path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax'];
    }
}
