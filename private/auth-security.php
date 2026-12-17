<?php
declare(strict_types=1);

const AUTH_WINDOW = 900;
const AUTH_IDLE = 1800;
const AUTH_MAX_AGE = 43200;

function auth_expired(array $session, int $now): bool {
    if (!isset($session['uid'])) return false;
    $started = $session['auth_started'] ?? 0;
    $seen = $session['auth_seen'] ?? 0;
    return !is_int($started) || !is_int($seen) || $started <= 0 ||
        $seen < $started || $seen > $now ||
        $now - $seen >= AUTH_IDLE || $now - $started >= AUTH_MAX_AGE;
}

function auth_rate_state(array $row, int $now): array {
    $window = (int)$row['janela'];
    if ($window > $now || $now - $window >= AUTH_WINDOW) {
        return ['quantidade'=>0, 'janela'=>$now];
    }
    return ['quantidade'=>max(0,(int)$row['quantidade']), 'janela'=>$window];
}

function auth_rate_keys(string $ip, string $email): array {
    // Keep the previous per-IP/email key; add a separate per-IP ceiling.
    // REMOTE_ADDR is supplied by the web server; do not trust client headers.
    $keys = [
        hash('sha256',$ip.':'.$email)=>8,
        hash('sha256','ip:'.$ip)=>40
    ];
    ksort($keys);
    return $keys;
}

function auth_reserve_attempt(PDO $db, string $ip, string $email, int $now): void {
    $keys = auth_rate_keys($ip,$email);
    $db->beginTransaction();
    try {
        $states = [];
        foreach ($keys as $key=>$limit) {
            q($db,'INSERT INTO tentativas(chave,quantidade,janela) VALUES(?,0,?) ON DUPLICATE KEY UPDATE chave=chave',[$key,$now]);
            $row = one($db,'SELECT * FROM tentativas WHERE chave=? FOR UPDATE',[$key]);
            if (!$row) throw new RuntimeException('Falha ao validar tentativas');
            $state = auth_rate_state($row,$now);
            if ($state['quantidade'] >= $limit) {
                throw new InvalidArgumentException('Muitas tentativas. Tente novamente em 15 minutos.');
            }
            $states[$key] = $state;
        }
        foreach ($states as $key=>$state) {
            q($db,'UPDATE tentativas SET quantidade=?,janela=? WHERE chave=?',
                [$state['quantidade']+1,$state['janela'],$key]);
        }
        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

function auth_end_session(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'=>time()-3600, 'path'=>$p['path'], 'domain'=>$p['domain'],
            'secure'=>$p['secure'], 'httponly'=>$p['httponly'],
            'samesite'=>$p['samesite'] ?: 'Lax'
        ]);
    }
    session_destroy();
}
