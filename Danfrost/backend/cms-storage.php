<?php

function cms_database_enabled()
{
    return getenv('SUPABASE_DB_URL') !== false && trim((string) getenv('SUPABASE_DB_URL')) !== '';
}

function cms_database_connection()
{
    static $connection = null;
    if ($connection instanceof PDO) {
        return $connection;
    }
    $url = trim((string) getenv('SUPABASE_DB_URL'));
    if ($url === '') {
        throw new RuntimeException('SUPABASE_DB_URL is required for persistent CMS storage.');
    }
    $parts = parse_url($url);
    if ($parts === false || empty($parts['host']) || empty($parts['path'])) {
        throw new RuntimeException('SUPABASE_DB_URL is not a valid PostgreSQL connection URL.');
    }
    $host = $parts['host'];
    $port = isset($parts['port']) ? (int) $parts['port'] : 5432;
    $database = ltrim($parts['path'], '/');
    $username = rawurldecode($parts['user'] ?? '');
    $password = rawurldecode($parts['pass'] ?? '');
    if ($database === '' || $username === '') {
        throw new RuntimeException('SUPABASE_DB_URL must include a database name and username.');
    }
    $query = [];
    if (isset($parts['query'])) {
        parse_str($parts['query'], $query);
    }
    $sslmode = isset($query['sslmode']) ? (string) $query['sslmode'] : 'require';
    if (!in_array($sslmode, ['require', 'verify-ca', 'verify-full'], true)) {
        $sslmode = 'require';
    }
    $dsn = 'pgsql:host=' . $host . ';port=' . $port . ';dbname=' . $database . ';sslmode=' . $sslmode;
    $connection = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => true,
    ]);
    cms_database_initialize($connection);
    return $connection;
}

function cms_database_initialize($connection)
{
    $connection->exec("CREATE TABLE IF NOT EXISTS cms_collections (
        collection_name text PRIMARY KEY,
        records jsonb NOT NULL DEFAULT '[]'::jsonb,
        updated_at timestamptz NOT NULL DEFAULT now()
    )");
    $connection->exec("CREATE TABLE IF NOT EXISTS cms_storage_lock (
        lock_id smallint PRIMARY KEY CHECK (lock_id = 1)
    )");
    $connection->exec('INSERT INTO cms_storage_lock (lock_id) VALUES (1) ON CONFLICT DO NOTHING');
    $connection->exec("CREATE TABLE IF NOT EXISTS cms_sessions (
        session_id text PRIMARY KEY,
        payload text NOT NULL,
        expires_at timestamptz NOT NULL
    )");
    $connection->exec('ALTER TABLE cms_collections ENABLE ROW LEVEL SECURITY');
    $connection->exec('ALTER TABLE cms_storage_lock ENABLE ROW LEVEL SECURITY');
    $connection->exec('ALTER TABLE cms_sessions ENABLE ROW LEVEL SECURITY');

    // Seed content from the checked-in CMS files once. Authentication, enquiries,
    // activity and rate-limit records are intentionally created fresh per database.
    $seedCollections = [
        'pages', 'products', 'categories', 'navigation', 'seo', 'redirects', 'settings', 'media', 'migrations',
    ];
    $seed = $connection->prepare(
        'INSERT INTO cms_collections (collection_name, records) VALUES (:name, CAST(:records AS jsonb)) ON CONFLICT (collection_name) DO NOTHING'
    );
    foreach ($seedCollections as $name) {
        $path = __DIR__ . '/data/' . $name . '.json';
        $records = is_file($path) ? file_get_contents($path) : '[]';
        $decoded = is_string($records) ? json_decode($records, true) : null;
        if (!is_string($records) || !is_array($decoded) || json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('The initial CMS data file is invalid: ' . $name);
        }
        $seed->execute([':name' => $name, ':records' => $records]);
    }
}

class CmsDatabaseSessionHandler implements SessionHandlerInterface
{
    private $connection;

    public function __construct($connection)
    {
        $this->connection = $connection;
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $statement = $this->connection->prepare(
            'SELECT payload FROM cms_sessions WHERE session_id = :id AND expires_at > now()'
        );
        $statement->execute([':id' => $id]);
        $row = $statement->fetch();
        return $row ? (string) $row['payload'] : '';
    }

    public function write(string $id, string $data): bool
    {
        $statement = $this->connection->prepare(
            "INSERT INTO cms_sessions (session_id, payload, expires_at) VALUES (:id, :payload, now() + (CAST(:ttl AS integer) * interval '1 second')) "
            . 'ON CONFLICT (session_id) DO UPDATE SET payload = EXCLUDED.payload, expires_at = EXCLUDED.expires_at'
        );
        return $statement->execute([
            ':id' => $id,
            ':payload' => $data,
            ':ttl' => (int) ini_get('session.gc_maxlifetime'),
        ]);
    }

    public function destroy(string $id): bool
    {
        $statement = $this->connection->prepare('DELETE FROM cms_sessions WHERE session_id = :id');
        return $statement->execute([':id' => $id]);
    }

    public function gc(int $max_lifetime): int|false
    {
        $statement = $this->connection->prepare('DELETE FROM cms_sessions WHERE expires_at <= now()');
        return $statement->execute() ? $statement->rowCount() : false;
    }
}

function cms_start_session()
{
    // Keep PHP file sessions and the Supabase-backed session handler aligned
    // with the CMS's 30-minute idle timeout.
    ini_set('session.gc_maxlifetime', '1800');
    if (cms_database_enabled()) {
        session_set_save_handler(new CmsDatabaseSessionHandler(cms_database_connection()), true);
    }
    session_start();
}

function cms_data_directory()
{
    if (cms_database_enabled()) {
        return sys_get_temp_dir();
    }
    if (getenv('VERCEL') === '1') {
        throw new RuntimeException('Configure SUPABASE_DB_URL before using the CMS on Vercel.');
    }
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
        $connection = cms_database_connection();
        $connection->beginTransaction();
        try {
            $connection->query('SELECT lock_id FROM cms_storage_lock WHERE lock_id = 1 FOR UPDATE')->fetch();
            $result = $callback();
            $connection->commit();
            return $result;
        } catch (Throwable $error) {
            if ($connection->inTransaction()) {
                $connection->rollBack();
            }
            throw $error;
        }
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
        $statement = cms_database_connection()->prepare(
            'SELECT records::text AS records FROM cms_collections WHERE collection_name = :name'
        );
        $statement->execute([':name' => $collection]);
        $row = $statement->fetch();
        if (!$row) {
            return [];
        }
        $records = json_decode((string) $row['records'], true);
        if (!is_array($records) || json_last_error() !== JSON_ERROR_NONE) {
            throw new RuntimeException('CMS data is unreadable: ' . $collection);
        }
        return $records;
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
        $encoded = json_encode(array_values($records), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            throw new RuntimeException('CMS data could not be encoded: ' . $collection);
        }
        $statement = cms_database_connection()->prepare(
            'INSERT INTO cms_collections (collection_name, records, updated_at) VALUES (:name, CAST(:records AS jsonb), now()) '
            . 'ON CONFLICT (collection_name) DO UPDATE SET records = EXCLUDED.records, updated_at = EXCLUDED.updated_at'
        );
        $statement->execute([':name' => $collection, ':records' => $encoded]);
        return;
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
