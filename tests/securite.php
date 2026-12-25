<?php
// Tests de l'accès admin et du pointage : php tests/securite.php
// L'application est copiée dans un dossier temporaire ; config/ n'est jamais touché.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

$root = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/helloboard-test-' . bin2hex(random_bytes(4));
mkdir("$tmp/config/campaigns", 0755, true);
foreach (['public', 'src', 'templates'] as $dir) {
    exec('cp -R ' . escapeshellarg("$root/$dir") . ' ' . escapeshellarg("$tmp/$dir"));
}

$port = random_int(20000, 40000);
$server = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', "$tmp/public"],
    [['file', '/dev/null', 'r'], ['file', "$tmp/server.log", 'w'], ['file', "$tmp/server.log", 'a']], $pipes,
    null, ['PHP_CLI_SERVER_WORKERS' => '4'] + getenv());
register_shutdown_function(function () use ($server, $tmp) {
    // Les processus de travail survivent à l'arrêt du serveur : on les arrête d'abord
    exec('pkill -P ' . proc_get_status($server)['pid']);
    proc_terminate($server);
    exec('rm -rf ' . escapeshellarg($tmp));
});
usleep(700000);

$failures = 0;
function check($label, $ok) {
    global $failures;
    echo ($ok ? '  ok    ' : '  ECHEC ') . $label . "\n";
    if (!$ok) $failures++;
}

/** Un navigateur : garde ses cookies d'une requête à l'autre. */
class Browser {
    public $cookies = [];
    public $csrf = '';
    public $setCookie = '';

    function request($method, $path, $body = null, $headers = []) {
        global $port;
        $ch = curl_init("http://127.0.0.1:$port/$path");
        $cookie = implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIE => $cookie,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => function ($c, $line) {
                if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $line, $m)) {
                    $this->cookies[$m[1]] = $m[2];
                    $this->setCookie = trim($line);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, is_array($body) ? http_build_query($body) : $body);
        $html = curl_exec($ch);
        if (preg_match('/name="csrf-token" content="([0-9a-f]+)"/', $html, $m)) $this->csrf = $m[1];
        return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $html];
    }
    function get($path) { return $this->request('GET', $path); }
    function post($path, $body = []) { return $this->request('POST', $path, $body); }
    function checkin($changes) {
        return $this->request('POST', 'admin.php?action=sync_checkins&campaign=essai', json_encode(['changes' => $changes]),
            ['Content-Type: application/json', 'X-CSRF-Token: ' . $this->csrf]);
    }
    function login($password) {
        $r = $this->post('admin.php', ['login' => 1, 'password' => $password]);
        $this->get('admin.php');
        return $r;
    }
}

function settings($data = null) {
    global $tmp;
    if ($data !== null) file_put_contents("$tmp/config/settings.json", json_encode($data));
    return json_decode(file_get_contents("$tmp/config/settings.json"), true);
}
function campaign() {
    global $tmp;
    file_put_contents("$tmp/config/campaigns/essai.json", json_encode(['slug' => 'essai', 'title' => 'Essai', 'formType' => 'Event', 'shareToken' => 'x']));
}
function campaignExists() { global $tmp; clearstatcache(); return is_file("$tmp/config/campaigns/essai.json"); }

echo "Sans mot de passe\n";
$b = new Browser;
[$code, $html] = $b->get('admin.php');
check("l'admin est fermée", $code === 503 && !str_contains($html, 'Mes Tableaux'));
[$code, $html] = $b->post('admin.php', ['login' => 1]);
check('une connexion sans mot de passe est refusée', $code === 503);
$b->post('index.php', ['login' => 1]);
check("l'accueil reste fermé", str_contains($b->get('index.php')[1], 'Espace Privé'));

echo "Connexion\n";
settings(['clientId' => 'x', 'clientSecret' => 'y', 'orgSlug' => 'o', 'adminPassword' => 'motdepasse-1']);
campaign();
mkdir("$tmp/config/checkins");
file_put_contents("$tmp/config/checkins/essai.json", '{"7":1,"ancien":1}'); // pointages d'avant SQLite
$b = new Browser;
$b->get('admin.php');
$s = settings();
check('le mot de passe est haché et effacé du fichier', !isset($s['adminPassword']) && password_verify('motdepasse-1', $s['adminPasswordHash']));
check('les autres réglages sont conservés', $s['clientSecret'] === 'y');
$before = $b->cookies['PHPSESSID'];
[$code] = $b->login('motdepasse-1');
check('le bon mot de passe ouvre', $code === 303 && str_contains($b->get('admin.php')[1], 'Mes Tableaux'));
check('la session change à la connexion', $before !== $b->cookies['PHPSESSID']);
check('le cookie est HttpOnly et SameSite', stripos($b->setCookie, 'httponly') !== false && stripos($b->setCookie, 'samesite=lax') !== false);
$r = new Browser;
$r->post('index.php', ['login' => 1, 'password' => 'motdepasse-1', 'remember' => 1]);
check('« Se souvenir de moi » garde la connexion 30 jours', stripos($r->setCookie, 'expires=') !== false && str_contains($r->get('admin.php')[1], 'Mes Tableaux'));

echo "Liens piégés\n";
$b->get('admin.php?action=delete&campaign=essai');
check('un lien ne supprime pas la campagne', campaignExists());
[$code] = $b->post('admin.php?action=delete&campaign=essai');
check('un formulaire sans jeton non plus', $code === 403 && campaignExists());
$b->get('admin.php?action=toggle_archive&campaign=essai');
check('un lien n\'archive pas', empty(json_decode(file_get_contents("$tmp/config/campaigns/essai.json"), true)['archived']));
[$code] = $b->post('admin.php', ['save_settings' => 1, 'clientId' => 'pirate', 'clientSecret' => '', 'orgSlug' => '']);
check('les réglages exigent le jeton', $code === 403 && settings()['clientId'] === 'x');
$b->post('admin.php', ['save_settings' => 1, 'clientId' => 'x2', 'clientSecret' => 'y', 'orgSlug' => 'o', 'csrf' => $b->csrf]);
check('avec le jeton, les réglages changent et le mot de passe reste', settings()['clientId'] === 'x2' && !empty(settings()['adminPasswordHash']));

echo "Pointage à plusieurs\n";
$phones = [new Browser, new Browser];
foreach ($phones as $p) $p->login('motdepasse-1');
$state = json_decode($phones[0]->get('admin.php?action=sync_checkins&campaign=essai')[1], true);
check('les anciens pointages sont repris', $state == ['7' => 1, 'ancien' => 1]);
$phones[0]->checkin(['7' => 0, 'ancien' => 0]);
$state = json_decode($phones[1]->get('admin.php?action=sync_checkins&campaign=essai')[1], true);
check('une fois retirés, ils ne reviennent pas', $state == []);
$phones[0]->checkin(['101' => 1]);
$phones[1]->checkin(['202' => 1]);
$state = json_decode($phones[0]->get('admin.php?action=sync_checkins&campaign=essai')[1], true);
check('les deux pointages sont gardés', $state == ['101' => 1, '202' => 1]);
$phones[1]->checkin(['101' => 0]);
$state = json_decode($phones[0]->get('admin.php?action=sync_checkins&campaign=essai')[1], true);
check('retirer un pointage laisse les autres', $state == ['202' => 1]);
$multi = curl_multi_init();
$handles = [];
for ($i = 0; $i < 40; $i++) {
    // Une session par requête : PHP ne les met donc pas à la file, elles se croisent vraiment
    $p = new Browser;
    $p->login('motdepasse-1');
    $ch = curl_init("http://127.0.0.1:$port/admin.php?action=sync_checkins&campaign=essai");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => json_encode(['changes' => ["p$i" => 1]]),
        CURLOPT_COOKIE => 'PHPSESSID=' . $p->cookies['PHPSESSID'], CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-CSRF-Token: ' . $p->csrf]]);
    curl_multi_add_handle($multi, $ch);
    $handles[] = $ch;
}
do { curl_multi_exec($multi, $running); curl_multi_select($multi, 0.1); } while ($running);
$state = json_decode($phones[0]->get('admin.php?action=sync_checkins&campaign=essai')[1], true);
check('40 pointages simultanés, aucun perdu (' . count($state) . '/41)', count($state) === 41);
[$code] = $phones[0]->request('POST', 'admin.php?action=sync_checkins&campaign=essai', '{"changes":{"999":1}}', ['Content-Type: application/json']);
check('un pointage sans jeton est refusé', $code === 403);

echo "Changement de mot de passe\n";
[, $html] = $b->post('admin.php?action=settings', ['change_password' => 1, 'currentPassword' => 'faux', 'newPassword' => 'motdepasse-2', 'confirmPassword' => 'motdepasse-2', 'csrf' => $b->csrf]);
check("l'ancien mot de passe est exigé", str_contains($html, 'Mot de passe incorrect') && password_verify('motdepasse-1', settings()['adminPasswordHash']));
$b->post('admin.php?action=settings', ['change_password' => 1, 'currentPassword' => 'motdepasse-1', 'newPassword' => 'motdepasse-2', 'confirmPassword' => 'motdepasse-2', 'csrf' => $b->csrf]);
check('le mot de passe change', password_verify('motdepasse-2', settings()['adminPasswordHash']));
check("l'appareil qui l'a changé reste connecté", str_contains($b->get('admin.php')[1], 'Mes Tableaux'));
check('les autres sont déconnectés', !str_contains($phones[0]->get('admin.php')[1], 'Mes Tableaux'));

$b->get('admin.php');
$b->post('admin.php?action=delete&campaign=essai', ['csrf' => $b->csrf]);
check('avec le jeton, la suppression fonctionne', !campaignExists());
$live = new PDO("sqlite:$tmp/config/live.db");
check('les pointages partent avec la campagne', (int)$live->query('SELECT COUNT(*) FROM checkins')->fetchColumn() === 0 && !is_file("$tmp/config/checkins/essai.json"));

echo "Essais limités\n";
$live->exec('DELETE FROM login_attempts');
$x = new Browser;
$handles = [];
for ($i = 0; $i < 30; $i++) {
    $ch = curl_init("http://127.0.0.1:$port/admin.php");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POSTFIELDS => ['login' => 1, 'password' => "faux$i"]]);
    curl_multi_add_handle($multi, $ch);
    $handles[] = $ch;
}
do { curl_multi_exec($multi, $running); curl_multi_select($multi, 0.1); } while ($running);
$tried = count(array_filter($handles, fn($ch) => str_contains(curl_multi_getcontent($ch), 'Mot de passe incorrect')));
check("30 essais simultanés, 10 seulement sont vérifiés ($tried)", $tried === 10);
[$code, $html] = $x->post('admin.php', ['login' => 1, 'password' => 'motdepasse-2']);
check('le onzième est bloqué, même juste', $code === 200 && str_contains($html, 'Trop d'));

settings(['adminPassword' => 'motdepasse-3'] + settings());
[$code] = $x->login('motdepasse-3');
check('redéfinir le mot de passe par FTP débloque', $code === 303);

$log = file_get_contents("$tmp/server.log");
check('aucune erreur PHP', !preg_match('/PHP (Warning|Fatal|Notice|Deprecated|Parse)/', $log));
if (preg_match_all('/PHP (Warning|Fatal|Notice|Deprecated|Parse).*/', $log, $m)) echo implode("\n", array_unique($m[0])) . "\n";

echo $failures ? "\n$failures échec(s)\n" : "\nTout est vert\n";
exit($failures ? 1 : 0);
