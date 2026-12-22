<?php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/auth.php';

final class ParadoxProblem extends RuntimeException {}

final class Paradox
{
    public const DAY = '2026-12-09'; // ۱۸ آذر ۱۴۰۵ in Asia/Tehran
    public const FIELDS = ['full_name' => 'نام و نام خانوادگی', 'grade' => 'پایه', 'class_name' => 'کلاس'];

    public function __construct(private PDO $db, private ?array $policy, private ?Closure $clock = null) {}

    public static function readPolicy(string $file): ?array
    {
        $path = $file === '' ? false : realpath($file);
        $root = realpath(dirname(__DIR__, 2)) . DIRECTORY_SEPARATOR;
        if (!$path || strncasecmp($path, $root, strlen($root)) === 0 || !is_file($path) || !is_readable($path) || filesize($path) > 12000) {
            return null;
        }
        $p = json_decode((string) file_get_contents($path), true);
        if (!is_array($p) || ($p['approved'] ?? false) !== true || ($p['identity'] ?? '') !== 'student_account'
            || !is_string($p['terms'] ?? null) || trim($p['terms']) === ''
            || !is_string($p['minimum_tier'] ?? null) || !isset(Auth::TIER_LEVELS[$p['minimum_tier']])
            || !is_string($p['time_tehran'] ?? null) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $p['time_tehran'])
            || !is_array($p['fields'] ?? null) || !is_array($p['eligible_grade_ids'] ?? null)) {
            return null;
        }
        foreach ($p['fields'] as $key => $mode) {
            if (!isset(self::FIELDS[$key]) || !in_array($mode, ['optional', 'required'], true)) return null;
        }
        foreach ($p['eligible_grade_ids'] as $id) {
            if (!is_int($id) || $id < 1) return null;
        }
        $p['cutoff'] = (new DateTimeImmutable(self::DAY . ' ' . $p['time_tehran'], new DateTimeZone('Asia/Tehran')))->getTimestamp();
        $p['hash'] = hash('sha256', json_encode($p, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return $p;
    }

    private function now(): int { return $this->clock ? ($this->clock)() : time(); }

    private function locked(Closure $action): mixed
    {
        // Recheck deadline and eligibility after acquiring the same lock used by close and export.
        $this->db->exec('BEGIN IMMEDIATE');
        try {
            $result = $action();
            $this->db->exec('COMMIT');
            return $result;
        } catch (Throwable $e) {
            $this->db->exec('ROLLBACK');
            throw $e;
        }
    }

    private function query(string $sql, array $args = []): PDOStatement
    {
        $s = $this->db->prepare($sql);
        $s->execute($args);
        return $s;
    }

    public function state(): array
    {
        $row = $this->query('SELECT * FROM qcat_paradox_event WHERE id=1')->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Missing event configuration');
        $latestEnd = (new DateTimeImmutable(self::DAY . ' 00:00', new DateTimeZone('Asia/Tehran')))->modify('+1 day')->getTimestamp();
        $ended = $row['closed_at'] !== null || $this->now() >= ($row['cutoff'] === null ? $latestEnd : (int)$row['cutoff']);
        $row['status'] = $ended ? 'closed' : ($this->policy && $row['policy_hash'] === $this->policy['hash'] ? 'open' : 'pending');
        return $row;
    }

    public function own(int $id): ?array
    {
        return $this->query('SELECT * FROM qcat_paradox_entries WHERE user_id=?', [$id])->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function admin(?array $actor): void
    {
        if (!$actor || ($actor['role'] ?? '') !== 'admin' || empty($actor['id'])) {
            throw new ParadoxProblem('این بخش فقط در دسترس مدیر انجمن است.', 403);
        }
    }

    private function audit(int $id, string $action, ?int $value): void
    {
        $this->query('INSERT INTO qcat_paradox_audit(admin_id,action,occurred_at,value) VALUES(?,?,?,?)', [$id,$action,$this->now(),$value]);
    }

    public function configure(?array $actor, string $operation, int $revision, string $time): void
    {
        $this->admin($actor);
        $this->locked(function () use ($actor, $operation, $revision, $time) {
            $s = $this->state();
            if ((int)$s['revision'] !== $revision) throw new ParadoxProblem('وضعیت تغییر کرده است. صفحه را دوباره بخوانید.', 409);
            if ($s['status'] === 'closed') throw new ParadoxProblem('ثبت‌نام پایان یافته است.', 409);
            if ($operation === 'close' && $s['cutoff'] !== null) {
                $this->query('UPDATE qcat_paradox_event SET closed_at=?, revision=revision+1 WHERE id=1', [$this->now()]);
                $this->audit((int)$actor['id'], 'close', null);
            } elseif ($operation === 'configure' && $this->policy && $time === $this->policy['time_tehran'] && $this->policy['cutoff'] > $this->now()) {
                $this->query('UPDATE qcat_paradox_event SET cutoff=?, policy_hash=?, revision=revision+1 WHERE id=1', [$this->policy['cutoff'],$this->policy['hash']]);
                $this->audit((int)$actor['id'], 'configure', $this->policy['cutoff']);
            } else {
                throw new ParadoxProblem('ساعت و شرایط باید با تأییدیهٔ معتبر مدرسه منطبق باشند.', 422);
            }
        });
    }

    public function enroll(?array $user, array $input): bool
    {
        if (!$user || empty($user['id'])) throw new ParadoxProblem('برای ادامه وارد حساب خود شوید.', 401);
        $id = (int)$user['id'];
        if ($this->own($id)) return false;
        $this->locked(function () use ($id) {
            if ($this->own($id)) return;
            if ($this->state()['status'] !== 'open') {
                throw new ParadoxProblem('ثبت‌نام در حال حاضر باز نیست.', 409);
            }
            $now = $this->now();
            $limit = $this->query('SELECT window_start,attempts FROM qcat_paradox_limits WHERE user_id=?',[$id])->fetch(PDO::FETCH_ASSOC);
            if (!$limit || $now - (int)$limit['window_start'] >= 60) {
                $this->query('INSERT INTO qcat_paradox_limits(user_id,window_start,attempts) VALUES(?,?,1)
                    ON CONFLICT(user_id) DO UPDATE SET window_start=excluded.window_start,attempts=1',[$id,$now]);
            } elseif ((int)$limit['attempts'] < 12) {
                $this->query('UPDATE qcat_paradox_limits SET attempts=attempts+1 WHERE user_id=?',[$id]);
            } else {
                throw new ParadoxProblem('تعداد درخواست‌ها زیاد است. یک دقیقه دیگر دوباره تلاش کنید.',429);
            }
        });
        return $this->locked(function () use ($user, $input, $id) {
            if ($this->own($id)) return false; // Receipt for a committed prior request, even if the window just closed.
            if ($this->state()['status'] !== 'open') throw new ParadoxProblem('ثبت‌نام در حال حاضر باز نیست.', 409);
            if (($input['policy'] ?? '') !== $this->policy['hash'] || ($input['accept'] ?? '') !== 'yes') {
                throw new ParadoxProblem('شرایط فعلی را مطالعه و تأیید کنید.', 422);
            }
            $profile = $this->query('SELECT u.*,p.grade_id,g.title_fa FROM users u LEFT JOIN student_profiles p ON p.user_id=u.id LEFT JOIN grades g ON g.id=p.grade_id WHERE u.id=?', [$id])->fetch(PDO::FETCH_ASSOC);
            if (!$profile || !$profile['is_active'] || $profile['role'] !== 'student'
                || ($this->policy['eligible_grade_ids'] && !in_array((int)$profile['grade_id'], $this->policy['eligible_grade_ids'], true))) {
                throw new ParadoxProblem('حساب شما شرایط تأییدشدهٔ این رویداد را ندارد.', 403);
            }
            if ($this->policy['minimum_tier'] !== 'UNPAID') {
                $tier = Auth::getEffectiveTier($profile);
                if (Auth::TIER_LEVELS[$tier] < Auth::TIER_LEVELS[$this->policy['minimum_tier']]) {
                    throw new ParadoxProblem('دسترسی لازم برای ثبت‌نام در حساب شما فعال نیست.', 403);
                }
            }
            $data = array_fill_keys(array_keys(self::FIELDS), null);
            foreach ($this->policy['fields'] as $key => $mode) {
                $v = match ($key) {
                    'full_name' => $profile['full_name'],
                    'grade' => $profile['title_fa'],
                    'class_name' => $input['class_name'] ?? '',
                };
                if ($v !== null && (!is_string($v) || !preg_match('/\A[^\p{Cc}]{0,128}\z/u', $v))) {
                    throw new ParadoxProblem('مقدار «' . self::FIELDS[$key] . '» معتبر نیست.', 422);
                }
                $v = trim((string)$v);
                if ($mode === 'required' && $v === '') throw new ParadoxProblem('تکمیل «' . self::FIELDS[$key] . '» الزامی است.', 422);
                $data[$key] = $v === '' ? null : $v;
            }
            $now = $this->now();
            if ($now >= $this->policy['cutoff']) throw new ParadoxProblem('مهلت ثبت‌نام پایان یافته است.', 409);
            $this->query('INSERT INTO qcat_paradox_entries(user_id,full_name,grade,class_name,accepted_policy,registered_at) VALUES (?,?,?,?,?,?)',
                [$id,$data['full_name'],$data['grade'],$data['class_name'],$this->policy['hash'],$now]);
            return true;
        });
    }

    public function entries(?array $admin, array $filters, int $page): array
    {
        $this->admin($admin);
        $where = []; $args = [];
        foreach (['grade','class_name'] as $field) {
            if ($filters[$field] !== '') { $where[] = "$field=?"; $args[] = $filters[$field]; }
        }
        if ($filters['search'] !== '') {
            $where[] = '(instr(full_name,?)>0 OR CAST(user_id AS TEXT)=?)';
            $args[] = $filters['search']; $args[] = $filters['search'];
        }
        $sql = ' FROM qcat_paradox_entries' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $total = (int)$this->query('SELECT COUNT(*)' . $sql, $args)->fetchColumn();
        $pages = max(1, (int)ceil($total/30));
        $page = max(1, min($pages,$page));
        $rows = $this->query('SELECT user_id,full_name,grade,class_name,registered_at' . $sql . ' ORDER BY registered_at,user_id LIMIT 30 OFFSET ' . (30*($page-1)), $args)->fetchAll(PDO::FETCH_ASSOC);
        return compact('total','page','pages','rows');
    }

    public static function csvCell(mixed $value): string
    {
        $str = (string)$value;
        return preg_match('/\A(?:[\t\r\n]|[\p{Z}\p{Cf}\x00-\x20]*[=+@\-＝＋＠－])/u', $str) ? "'" . $str : $str;
    }

    public function export(?array $admin)
    {
        $this->admin($admin);
        return $this->locked(function () use ($admin) {
            if ($this->state()['status'] !== 'closed') throw new ParadoxProblem('خروجی پس از بسته‌شدن ثبت‌نام در دسترس است.', 409);
            $out = fopen('php://temp', 'w+b');
            if (!$out || fwrite($out,"\xEF\xBB\xBF") !== 3) throw new RuntimeException('CSV preparation failed');
            $write = static function (array $row) use ($out) {
                if (fputcsv($out,$row,',','"','',"\r\n") === false) throw new RuntimeException('CSV write failed');
            };
            $write(['شناسهٔ حساب','نام و نام خانوادگی','پایه','کلاس','زمان ثبت به وقت تهران']);
            $query = $this->query('SELECT user_id,full_name,grade,class_name,registered_at FROM qcat_paradox_entries ORDER BY registered_at,user_id');
            $count = 0;
            while ($r = $query->fetch(PDO::FETCH_NUM)) {
                $r[4] = self::tehran((int)$r[4]);
                $write(array_map([self::class,'csvCell'],$r));
                $count++;
            }
            $this->audit((int)$admin['id'], 'export', $count);
            rewind($out);
            return $out;
        });
    }

    public static function tehran(int $unix): string
    {
        return (new DateTimeImmutable('@' . $unix))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('Y-m-d H:i:s');
    }
}
