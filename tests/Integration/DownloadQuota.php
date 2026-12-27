<?php

declare(strict_types=1);

// Run from the CLI against an explicitly selected local Joomla test installation.
if (PHP_SAPI !== 'cli' || !getenv('SWJ_TEST_ROOT')) {
    exit(1);
}

require getenv('SWJ_TEST_ROOT') . '/configuration.php';
$config = new JConfig();
$url    = rtrim($config->live_site, '/');
$host   = parse_url($url, PHP_URL_HOST);
$ip     = $host ? gethostbyname($host) : '';
if (!$host || !str_starts_with($ip, '127.') || !str_starts_with(gethostbyname($config->host), '127.')) {
    throw new RuntimeException('Use a local Joomla test site and database on loopback.');
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db       = new mysqli($config->host, $config->user, $config->password, $config->db);
$prefix   = $config->dbprefix;
$tables   = $prefix . 'swjprojects_';
$scalar   = static fn (string $sql) => $db->query($sql)->fetch_row()[0];
$params   = json_decode($scalar("SELECT params FROM {$prefix}extensions WHERE type='component' AND element='com_swjprojects'"));
$category = (int) $scalar("SELECT id FROM {$tables}categories WHERE state=1 AND access IN (0,1) AND parent_id>0 LIMIT 1");
if (!$category || !is_dir($params->files_folder . '/versions')) {
    throw new RuntimeException('A public category and configured version storage are required.');
}

$token  = 'a' . bin2hex(random_bytes(12));
$body   = 'quota-test-' . $token;
$ids    = [];
$files  = [];
$routes = [];
$insert = static function (string $table, string $fields, string $values) use ($db, $tables, &$ids): int {
    $db->query("INSERT INTO $tables$table ($fields) VALUES ($values)");

    return $ids[$table][] = $db->insert_id;
};
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        throw new RuntimeException($message);
    }

    echo "OK $message\n";
};

try {
    foreach (['paid', 'free'] as $type) {
        $project = $insert('projects', 'element, alias, catid, state, download_type', "'$type$token','$type$token',$category,1,'$type'");
        $version = $insert('versions', 'project_id, state, tag, major', "$project,1,'stable',1");
        $dir     = $params->files_folder . '/versions/' . $version;
        if (!mkdir($dir)) {
            throw new RuntimeException('Cannot create isolated version directory.');
        }

        $files[$type] = $dir . '/download.txt';
        file_put_contents($files[$type], $body);
        $routes[$type] = $url . '/?option=com_swjprojects&view=download&version_id=' . $version;
    }

    [$paid, $free]               = $ids['projects'];
    [$paidVersion, $freeVersion] = $ids['versions'];
    $fields                      = 'projects, `key`, state, `limit`, limit_count';
    $key                         = $insert('keys', $fields, "'$paid','$token',1,1,1");
    $duplicateRejected           = false;
    try {
        $insert('keys', $fields, "'$free','$token',0,1,5");
    } catch (mysqli_sql_exception $e) {
        $duplicateRejected = $e->getCode() === 1062;
    }
    $check($duplicateRejected, 'the same licence cannot be inserted for another project');
    $other     = $insert('keys', $fields, "'$paid','" . strtoupper($token) . "',1,1,5");
    $quota     = static fn () => (int) $scalar("SELECT limit_count FROM {$tables}keys WHERE id=$key");
    $downloads = static fn (int $id) => (int) $scalar("SELECT downloads FROM {$tables}versions WHERE id=$id");
    $request   = static function (string $route) use ($host, $ip): CurlHandle {
        $curl = curl_init($route);
        $port = parse_url($route, PHP_URL_PORT) ?: (parse_url($route, PHP_URL_SCHEME) === 'https' ? 443 : 80);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_PROXY          => '',
            CURLOPT_RESOLVE        => ["$host:$port:$ip"],
        ]);

        return $curl;
    };
    $expect = static function (string $route, int $status, string $label) use ($request, $check, $body): void {
        $curl = $request($route);
        $data = curl_exec($curl);
        $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $check($code === $status && ($status === 200 ? $data === $body : !str_contains((string) $data, $body)), "$label (HTTP $code)");
    };

    $paidUrl = $routes['paid'] . '&download_key=' . $token;
    $db->query("UPDATE {$tables}projects SET visible=0, update_server=1 WHERE id=$paid");
    $expect($paidUrl, 404, 'hidden version with a valid key');
    $expect($paidUrl . '&update_signature=bad', 404, 'invalid update signature');
    $expect($url . "/?option=com_swjprojects&view=download&project_id=$paid&download_key=$token", 404, 'hidden project');
    $expect($url . "/?option=com_swjprojects&view=download&element=paid$token&download_key=$token", 404, 'hidden element');
    $check($quota() === 1 && $downloads($paidVersion) === 0, 'hidden links leave both counters intact');
    $db->query("UPDATE {$tables}projects SET visible=1 WHERE id=$paid");
    $expect($routes['free'] . '&download_key=' . $token, 200, 'free with a paid key');
    $check($downloads($freeVersion) === 1 && $quota() === 1, 'free download leaves quota intact');
    $missing = $insert('versions', 'project_id, state, tag, major', "$free,1,'stable',2");
    $empty   = $insert('versions', 'project_id, state, tag, major', "$free,1,'stable',3");
    $dir     = $params->files_folder . '/versions/' . $empty;
    if (!mkdir($dir)) {
        throw new RuntimeException('Cannot create an empty version directory.');
    }
    $files['empty'] = $dir . '/download.zip';
    file_put_contents($files['empty'], '');
    $base = $url . '/?option=com_swjprojects&view=download&';
    $expect($base . 'project_id=' . $free, 200, 'project falls back to the last available release');
    $expect($base . 'element=free' . $token, 200, 'element falls back to the last available release');
    $expect($base . 'version_id=' . $missing, 404, 'no fallback for a specific missing version');
    $expect($base . 'version_id=' . $empty, 404, 'no fallback for a specific empty version');
    $check(
        $downloads($freeVersion) === 3 && $downloads($missing) === 0 && $downloads($empty) === 0,
        'only the delivered release is counted'
    );
    $expect($routes['paid'], 403, 'no licence');
    $expect($paidUrl . 'invalid', 403, 'invalid key');
    $db->query("UPDATE {$tables}keys SET state=0 WHERE id=$key");
    $expect($paidUrl, 403, 'disabled licence');
    $db->query("UPDATE {$tables}keys SET state=1, date_start=UTC_TIMESTAMP()+INTERVAL 1 DAY WHERE id=$key");
    $expect($paidUrl, 403, 'future licence');
    $db->query("UPDATE {$tables}keys SET date_start=NULL, date_end=UTC_TIMESTAMP()-INTERVAL 1 DAY WHERE id=$key");
    $expect($paidUrl, 403, 'expired licence');
    $db->query("UPDATE {$tables}keys SET date_end=NULL, projects='$free' WHERE id=$key");
    $expect($paidUrl, 403, 'wrong project');
    $db->query("UPDATE {$tables}keys SET projects='$paid' WHERE id=$key");
    unlink($files['paid']);
    $expect($paidUrl, 404, 'missing file');
    file_put_contents($files['paid'], '');
    $expect($paidUrl, 404, 'empty file');
    file_put_contents($files['paid'], $body);
    $check($quota() === 1 && $downloads($paidVersion) === 0, 'denials do not change either counter');

    // Hold the row until BOTH independent Joomla requests reach the update.
    // Two ordinary sequential requests would not reproduce the original race.
    $db->begin_transaction();
    $db->query("SELECT id FROM {$tables}keys WHERE id=$key FOR UPDATE");
    $pool    = curl_multi_init();
    $clients = [$request($paidUrl), $request($paidUrl)];
    foreach ($clients as $curl) {
        curl_multi_add_handle($pool, $curl);
    }

    $deadline = microtime(true) + 10;
    do {
        curl_multi_exec($pool, $running);
        curl_multi_select($pool, 0.02);
        $waiting = (int) $scalar("SELECT COUNT(*) FROM information_schema.processlist WHERE db=DATABASE() AND id<>CONNECTION_ID()
            AND info LIKE '%UPDATE%{$tables}versions%downloads%'");
    } while ($running && $waiting < 2 && microtime(true) < $deadline);
    $db->commit();
    $check($waiting >= 2, 'two requests reached the write before the lock was released');
    do {
        curl_multi_exec($pool, $running);
        curl_multi_select($pool, 0.02);
    } while ($running);

    $codes = [];
    foreach ($clients as $curl) {
        $codes[] = $code = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $data    = curl_multi_getcontent($curl);
        $check($code === 200 ? $data === $body : !str_contains((string) $data, $body), "concurrent response body (HTTP $code)");
        curl_multi_remove_handle($pool, $curl);
    }

    sort($codes);
    $check($codes === [200, 403] && $quota() === 0 && $downloads($paidVersion) === 1, 'exactly one delivery and one debit');
    $expect($paidUrl, 403, 'exhausted licence');
    $db->query("UPDATE {$tables}keys SET projects='-1', limit_count=2 WHERE id=$key");
    $expect($url . '/?option=com_swjprojects&view=download&project_id=' . $paid . '&download_key=' . $token, 200, 'global licence by project');
    $check($quota() === 1, 'global licence charged once');
    $db->query("UPDATE {$tables}keys SET `limit`=0 WHERE id=$key");
    $expect($paidUrl, 200, 'unlimited global licence');
    $check($quota() === 1 && $downloads($paidVersion) === 3, 'unlimited delivery increments statistics only');
    $check((int) $scalar("SELECT limit_count FROM {$tables}keys WHERE id=$other") === 5, 'case-distinct key untouched');
} finally {
    $db->rollback();
    foreach ($files as $file) {
        if (is_file($file)) {
            unlink($file);
        }
        rmdir(dirname($file));
    }
    foreach (array_reverse($ids) as $table => $rows) {
        $db->query("DELETE FROM $tables$table WHERE id IN (" . implode(',', $rows) . ')');
    }
}
