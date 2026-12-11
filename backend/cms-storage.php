<?php

function cms_database_enabled()
{
    return trim((string) getenv('SUPABASE_DB_URL')) !== '';
}

function cms_database_connection()
{
    static $connection = null;
    if ($connection instanceof PDO) return $connection;
    $parts = parse_url((string) getenv('SUPABASE_DB_URL'));
    if (!$parts || empty($parts['host']) || empty($parts['user']) || empty($parts['path'])) {
        throw new RuntimeException('SUPABASE_DB_URL must be a valid PostgreSQL connection URL.');
    }
    
$query = [];
parse_str($parts['query'] ?? '', $query);


// Extract the Neon endpoint ID from the hostname.
$endpointId = explode('.', $parts['host'])[0];

// Remove the pooler suffix if present.
$endpointId = preg_replace('/-pooler$/', '', $endpointId);

// Add the endpoint ID to the password for older PostgreSQL clients.
$password = 'endpoint=' . $endpointId . ';' .
    rawurldecode($parts['pass'] ?? '');

$connection = new PDO(
    'pgsql:host=' . $parts['host'] .
    ';port=' . ($parts['port'] ?? 5432) .
    ';dbname=' . ltrim($parts['path'], '/') .
    ';sslmode=require',
    rawurldecode($parts['user']),
    $password,
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]
);


    $connection->exec("CREATE TABLE IF NOT EXISTS cms_collections (collection_name text PRIMARY KEY, records jsonb NOT NULL DEFAULT '[]'::jsonb, updated_at timestamptz NOT NULL DEFAULT now())");
    $connection->exec("CREATE TABLE IF NOT EXISTS cms_storage_lock (lock_id smallint PRIMARY KEY CHECK (lock_id = 1))");
    $connection->exec("INSERT INTO cms_storage_lock (lock_id) VALUES (1) ON CONFLICT DO NOTHING");
    $connection->exec("CREATE TABLE IF NOT EXISTS cms_sessions (session_id text PRIMARY KEY, payload text NOT NULL, expires_at timestamptz NOT NULL)");
    foreach (['cms_collections', 'cms_storage_lock', 'cms_sessions'] as $table) $connection->exec("ALTER TABLE $table ENABLE ROW LEVEL SECURITY");
    $seed = $connection->prepare("INSERT INTO cms_collections (collection_name, records) VALUES (?, CAST(? AS jsonb)) ON CONFLICT DO NOTHING");
    foreach (['pages','products','categories','navigation','seo','redirects','settings','media','migrations','users'] as $name) {
        $file = __DIR__ . '/data/' . $name . '.json';
        $records = is_file($file) ? file_get_contents($file) : '[]';
        if (!is_array(json_decode($records, true))) throw new RuntimeException('Invalid seed data: ' . $name);
        $seed->execute([$name, $records]);
    }
    return $connection;
}

class CmsDatabaseSessionHandler implements SessionHandlerInterface
{
    private $db;
    public function __construct($db) { $this->db = $db; }
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function create_sid(): string { return bin2hex(random_bytes(32)); }
    public function validateId(string $id): bool {
        if (!preg_match('/\A[a-f0-9]{64}\z/i', $id)) return false;
        $q=$this->db->prepare('SELECT 1 FROM cms_sessions WHERE session_id=? AND expires_at>now()');
        $q->execute([$id]); return (bool)$q->fetchColumn();
    }
    public function read(string $id): string|false {
        $q = $this->db->prepare('SELECT payload FROM cms_sessions WHERE session_id=? AND expires_at>now()'); $q->execute([$id]);
        return ($row = $q->fetch()) ? $row['payload'] : '';
    }
    public function write(string $id, string $data): bool {
        $q = $this->db->prepare("INSERT INTO cms_sessions VALUES (?, ?, now()+(? * interval '1 second')) ON CONFLICT (session_id) DO UPDATE SET payload=excluded.payload, expires_at=excluded.expires_at");
        return $q->execute([$id, $data, (int)ini_get('session.gc_maxlifetime')]);
    }
    public function destroy(string $id): bool { $q=$this->db->prepare('DELETE FROM cms_sessions WHERE session_id=?'); return $q->execute([$id]); }
    public function gc(int $max_lifetime): int|false { return $this->db->exec('DELETE FROM cms_sessions WHERE expires_at<=now()'); }
}

function cms_start_session()
{
    ini_set('session.gc_maxlifetime', '1800');
    if (cms_database_enabled()) session_set_save_handler(new CmsDatabaseSessionHandler(cms_database_connection()), true);
    session_start();
}

function cms_data_directory()
{
    if (cms_database_enabled()) return sys_get_temp_dir();
    if (getenv('VERCEL') === '1') throw new RuntimeException('Set SUPABASE_DB_URL for persistent Vercel storage.');
    $configured = getenv('CMS_DATA_DIR');
    $directory = $configured !== false && $configured !== ''
        ? $configured
        : __DIR__ . '/data';

    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('CMS data directory could not be created.');
    }

    if ($configured !== false && $configured !== '') {
        $documentRoot = realpath(dirname(__DIR__));
        $dataRoot = realpath($directory);
        if ($documentRoot !== false && $dataRoot !== false
            && ($dataRoot === $documentRoot
                || strpos($dataRoot, $documentRoot . DIRECTORY_SEPARATOR) === 0)) {
            throw new RuntimeException('CMS_DATA_DIR must be outside the website document root.');
        }
    }

    @chmod($directory, 0700);
    return rtrim($directory, DIRECTORY_SEPARATOR);
}

function cms_collection_path($collection)
{
    $allowed = [
        'pages', 'products', 'categories', 'navigation', 'enquiries',
        'seo', 'redirects', 'users', 'settings', 'media', 'activity', 'login-attempts', 'migrations',
    ];
    if (!in_array($collection, $allowed, true)) {
        throw new InvalidArgumentException('Unknown CMS collection.');
    }

    return cms_data_directory() . DIRECTORY_SEPARATOR . $collection . '.json';
}

function cms_with_storage_lock($callback)
{
    if (cms_database_enabled()) {
        $db = cms_database_connection(); $db->beginTransaction();
        try { $db->query('SELECT lock_id FROM cms_storage_lock WHERE lock_id=1 FOR UPDATE'); $value=$callback(); $db->commit(); return $value; }
        catch (Throwable $error) { if ($db->inTransaction()) $db->rollBack(); throw $error; }
    }
    $lockPath = cms_data_directory() . DIRECTORY_SEPARATOR . '.cms.lock';
    $lock = fopen($lockPath, 'c');
    if ($lock === false) {
        throw new RuntimeException('CMS storage lock could not be opened.');
    }

    @chmod($lockPath, 0600);
    if (!flock($lock, LOCK_EX)) {
        fclose($lock);
        throw new RuntimeException('CMS storage lock could not be acquired.');
    }

    try {
        return $callback();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function cms_read_collection_unlocked($collection)
{
    if (cms_database_enabled()) {
        $q=cms_database_connection()->prepare('SELECT records::text AS records FROM cms_collections WHERE collection_name=?'); $q->execute([$collection]);
        $row=$q->fetch(); return $row ? (json_decode($row['records'], true) ?: []) : [];
    }
    $path = cms_collection_path($collection);
    if (!is_file($path)) {
        return [];
    }

    $contents = file_get_contents($path);
    $records = $contents === false ? null : json_decode($contents, true);
    if (!is_array($records) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('CMS data file is unreadable: ' . $collection);
    }

    return $records;
}

function cms_write_collection_unlocked($collection, $records)
{
    if (cms_database_enabled()) {
        $q=cms_database_connection()->prepare('INSERT INTO cms_collections (collection_name,records,updated_at) VALUES (?,CAST(? AS jsonb),now()) ON CONFLICT (collection_name) DO UPDATE SET records=excluded.records,updated_at=now()');
        $json=json_encode(array_values($records), JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE); if ($json===false) throw new RuntimeException('CMS records could not be encoded.'); $q->execute([$collection,$json]); return;
    }
    $path = cms_collection_path($collection);
    $temporaryPath = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    $encoded = json_encode(array_values($records), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($encoded === false || file_put_contents($temporaryPath, $encoded, LOCK_EX) === false) {
        @unlink($temporaryPath);
        throw new RuntimeException('CMS data could not be written: ' . $collection);
    }

    @chmod($temporaryPath, 0600);
    if (!rename($temporaryPath, $path)) {
        @unlink($temporaryPath);
        throw new RuntimeException('CMS data could not be saved: ' . $collection);
    }
    @chmod($path, 0600);
}

function cms_record_slug_redirect_unlocked($fromSlug, $toSlug, $collection, $recordId)
{
    $fromSlug = (string) $fromSlug;
    $toSlug = (string) $toSlug;
    if ($fromSlug === '' || $toSlug === '' || $fromSlug === $toSlug
        || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $fromSlug)
        || !preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $toSlug)) {
        return;
    }

    $redirects = cms_read_collection_unlocked('redirects');
    foreach ($redirects as &$redirect) {
        if (($redirect['toSlug'] ?? '') === $fromSlug) {
            $redirect['toSlug'] = $toSlug;
            $redirect['updatedAt'] = gmdate('c');
        }
    }
    unset($redirect);

    $redirects = array_values(array_filter($redirects, function ($redirect) use ($toSlug) {
        return ($redirect['fromSlug'] ?? '') !== $toSlug;
    }));

    $updated = false;
    foreach ($redirects as &$redirect) {
        if (($redirect['fromSlug'] ?? '') === $fromSlug) {
            $redirect['toSlug'] = $toSlug;
            $redirect['collection'] = $collection;
            $redirect['recordId'] = $recordId;
            $redirect['statusCode'] = 301;
            $redirect['updatedAt'] = gmdate('c');
            $updated = true;
            break;
        }
    }
    unset($redirect);

    if (!$updated) {
        $now = gmdate('c');
        $redirects[] = [
            'id' => 'redirect-' . substr(hash('sha256', $fromSlug), 0, 20),
            'fromSlug' => $fromSlug,
            'toSlug' => $toSlug,
            'collection' => $collection,
            'recordId' => $recordId,
            'statusCode' => 301,
            'createdAt' => $now,
            'updatedAt' => $now,
        ];
    }
    cms_write_collection_unlocked('redirects', $redirects);
}

function cms_read_collection($collection)
{
    return cms_with_storage_lock(function () use ($collection) {
        return cms_read_collection_unlocked($collection);
    });
}

function cms_save_record($collection, $record)
{
    return cms_with_storage_lock(function () use ($collection, $record) {
        $records = cms_read_collection_unlocked($collection);
        $now = gmdate('c');
        $id = isset($record['id']) ? (string) $record['id'] : bin2hex(random_bytes(8));
        $existingIndex = null;
        foreach ($records as $index => $existing) {
            if (isset($existing['id']) && hash_equals((string) $existing['id'], $id)) {
                $existingIndex = $index;
                break;
            }
        }

        $previousSlug = $existingIndex === null
            ? ''
            : (string) ($records[$existingIndex]['slug'] ?? '');
        $previousStatus = $existingIndex === null
            ? ''
            : (string) ($records[$existingIndex]['status'] ?? '');
        $record['id'] = $id;
        $record['createdAt'] = $existingIndex === null
            ? $now
            : ($records[$existingIndex]['createdAt'] ?? $now);
        $record['updatedAt'] = $now;

        if ($existingIndex === null) {
            array_unshift($records, $record);
        } else {
            $records[$existingIndex] = $record;
        }
        cms_write_collection_unlocked($collection, $records);
        if (in_array($collection, ['products', 'categories'], true)
            && $previousStatus === 'published'
            && ($record['status'] ?? '') === 'published'
            && $previousSlug !== '' && $previousSlug !== (string) ($record['slug'] ?? '')) {
            cms_record_slug_redirect_unlocked(
                $previousSlug,
                (string) ($record['slug'] ?? ''),
                $collection,
                $id
            );
        }
        return $record;
    });
}

function cms_delete_record($collection, $id)
{
    return cms_with_storage_lock(function () use ($collection, $id) {
        $records = cms_read_collection_unlocked($collection);
        $remaining = array_values(array_filter($records, function ($record) use ($id) {
            return !isset($record['id']) || !hash_equals((string) $record['id'], (string) $id);
        }));
        if (count($remaining) === count($records)) {
            return false;
        }
        cms_write_collection_unlocked($collection, $remaining);
        return true;
    });
}

function cms_log_activity($username, $action, $item)
{
    cms_save_record('activity', [
        'user' => $username,
        'action' => $action,
        'item' => $item,
    ]);
}

function cms_record_enquiry($enquiry)
{
    $enquiry['status'] = $enquiry['status'] ?? 'new';
    $enquiry['note'] = $enquiry['note'] ?? '';
    $enquiry['assignedTo'] = $enquiry['assignedTo'] ?? '';
    $enquiry['isSpam'] = $enquiry['isSpam'] ?? '0';
    $enquiry['followUps'] = $enquiry['followUps'] ?? [];
    return cms_save_record('enquiries', $enquiry);
}

function cms_update_enquiry($id, $changes, $followUp)
{
    return cms_with_storage_lock(function () use ($id, $changes, $followUp) {
        $updatedBy = isset($changes['updatedBy']) ? (string) $changes['updatedBy'] : 'Admin';
        $records = cms_read_collection_unlocked('enquiries');
        foreach ($records as $index => $record) {
            if (!isset($record['id']) || !hash_equals((string) $record['id'], (string) $id)) {
                continue;
            }

            foreach (['status', 'assignedTo', 'isSpam'] as $field) {
                if (array_key_exists($field, $changes)) {
                    $record[$field] = $changes[$field];
                }
            }

            $history = $record['followUps'] ?? [];
            if (is_string($history)) {
                if ($history === '') {
                    $history = [];
                } else {
                    $decodedHistory = json_decode($history, true);
                    if (!is_array($decodedHistory)) {
                        throw new RuntimeException('Enquiry follow-up history is unreadable.');
                    }
                    $history = $decodedHistory;
                }
            }
            if (!is_array($history)) {
                throw new RuntimeException('Enquiry follow-up history is invalid.');
            }
            if ($followUp !== '') {
                $history[] = [
                    'note' => $followUp,
                    'user' => $updatedBy,
                    'createdAt' => gmdate('c'),
                ];
                $record['note'] = $followUp;
            }

            $record['followUps'] = $history;
            $record['updatedAt'] = gmdate('c');
            $records[$index] = $record;
            cms_write_collection_unlocked('enquiries', $records);
            return $record;
        }
        return null;
    });
}
