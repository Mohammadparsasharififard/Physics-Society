<?php
declare(strict_types=1);
require_once __DIR__ . '/../auth.php';

final class AccountProblem extends RuntimeException {}

final class AuthController
{
    private static function value(array $input,string $key,int $max=128): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value) || !mb_check_encoding($value,'UTF-8') || mb_strlen($value)>$max || str_contains($value, chr(0))) {
            throw new AccountProblem('مقدار واردشده معتبر نیست.',422);
        }
        return $value;
    }

    private static function limit(string $action,string $subject,int $limit): void
    {
        $bucket = hash('sha256',$action . '/' . $subject);
        $now = time();
        // SQLite serializes the counter increment, including simultaneous attempts.
        $row = DB::query('INSERT INTO qcat_auth_limits(bucket,since,attempts) VALUES (:b,:now,1)
          ON CONFLICT(bucket) DO UPDATE SET attempts=CASE WHEN since<=:cutoff THEN 1 ELSE attempts+1 END,
          since=CASE WHEN since<=:cutoff THEN :now ELSE since END RETURNING attempts',
          ['b'=>$bucket,'now'=>$now,'cutoff'=>$now-900])->fetch();
        DB::execute('DELETE FROM qcat_auth_limits WHERE since < :old',['old'=>$now-86400]);
        if ((int)$row['attempts']>$limit) throw new AccountProblem('تعداد تلاش‌ها زیاد است. پس از ۱۵ دقیقه دوباره تلاش کنید.',429);
    }

    private static function newPassword(array $input,string $key): string
    {
        $value=self::value($input,$key,128);
        if (mb_strlen($value)<10 || strlen($value)>72) throw new AccountProblem('رمز باید حداقل ۱۰ نویسه و حداکثر ۷۲ بایت باشد.',422);
        return $value;
    }

    private static function email(array $input): ?string
    {
        $value=trim(self::value($input,'email',128));
        if ($value!=='' && !filter_var($value,FILTER_VALIDATE_EMAIL)) throw new AccountProblem('نشانی ایمیل معتبر وارد کنید.',422);
        return $value==='' ? null : $value;
    }

    public static function register(array $input): array
    {
        if (!Config::getBool('ACCOUNT_SIGNUP_ENABLED', true)) throw new AccountProblem('ساخت حساب اکنون بسته است.',403);
        self::limit('signup',$_SERVER['REMOTE_ADDR']??'local',6);
        $username=trim(self::value($input,'username',64));
        $name=trim(self::value($input,'full_name',128));
        $number=trim(self::value($input,'student_number',32));
        $email=self::email($input);
        if (!preg_match('/^[\p{L}\p{N}._-]{3,64}$/uD',$username) || $name==='') throw new AccountProblem('نام کامل و نام کاربری معتبر وارد کنید.',422);
        $grade=$input['grade_id']??null;
        if ($grade==='') $grade=null;
        if ($grade!==null && (!filter_var($grade,FILTER_VALIDATE_INT) || !DB::fetchOne('SELECT id FROM grades WHERE id=?',[$grade]))) {
            throw new AccountProblem('پایهٔ واردشده معتبر نیست.',422);
        }
        $hash=Auth::hashPassword(self::newPassword($input,'password'));
        $db=DB::getConnection();
        $db->exec('BEGIN IMMEDIATE');
        try {
            if (DB::fetchOne('SELECT id FROM users WHERE lower(username)=lower(?)',[$username])) throw new AccountProblem('ثبت این حساب امکان‌پذیر نیست.',409);
            $now=date('Y-m-d H:i:s');
            $userId=DB::insert('users',['username'=>$username,'hashed_password'=>$hash,'full_name'=>$name,
                'email'=>$email,'display_name'=>mb_substr($name,0,64),'role'=>'student','is_active'=>1,
                'must_change_password'=>0,'created_at'=>$now,'updated_at'=>$now]);
            DB::insert('student_profiles',['user_id'=>$userId,'grade_id'=>$grade,'student_number'=>$number?:null,
                'total_xp'=>0,'current_level'=>1,'current_streak'=>0,'max_streak'=>0,'updated_at'=>$now]);
            $user=DB::fetchOne('SELECT * FROM users WHERE id=?',[$userId]);
            $db->exec('COMMIT');
        } catch (Throwable $e) {
            $db->exec('ROLLBACK');
            if ($e instanceof PDOException && $e->getCode()==='23000') throw new AccountProblem('ثبت این حساب امکان‌پذیر نیست.',409);
            throw $e;
        }
        Auth::establish($user);
        return Auth::formatUser(Auth::getCurrentUser() ?? $user);
    }

    public static function login(array $input): array
    {
        $name=trim(self::value($input,'username',64));
        $password=self::value($input,'password',1024);
        self::limit('login-ip',$_SERVER['REMOTE_ADDR']??'local',60);
        self::limit('login-user',mb_strtolower($name),12);
        $user=DB::fetchOne('SELECT * FROM users WHERE LOWER(username)=LOWER(?)',[$name]);
        $hash=$user['hashed_password']??'$2y$12$aI9LDgYpNxl.pkfKaoQhAumg2s.uLFlm6Kg1AK3sJIXOVTQSrPrF.';
        if (!Auth::verifyPassword($password,$hash) || !$user || !$user['is_active']) {
            throw new AccountProblem('نام کاربری یا رمز عبور درست نیست.',401);
        }
        DB::execute('DELETE FROM qcat_auth_limits WHERE bucket=?',[hash('sha256','login-user/'.mb_strtolower($name))]);
        Auth::establish($user);
        return Auth::formatUser($user);
    }

    public static function updateProfile(array $input): array
    {
        $user=Auth::requireAuth();
        $data=[];
        foreach (['full_name'=>128,'display_name'=>64] as $key=>$max) {
            if (!array_key_exists($key,$input)) continue;
            $data[$key]=trim(self::value($input,$key,$max));
            if ($data[$key]==='') throw new AccountProblem('نام را کامل وارد کنید.',422);
        }
        if (array_key_exists('email',$input)) $data['email']=self::email($input);
        if ($data) {
            try { DB::update('users',$data+['updated_at'=>date('Y-m-d H:i:s')],'id=:id',['id'=>$user['id']]); }
            catch (PDOException $e) {
                if ($e->getCode()==='23000') throw new AccountProblem('ذخیرهٔ مشخصات با این ایمیل امکان‌پذیر نیست.',409);
                throw $e;
            }
        }
        return Auth::formatUser(Auth::requireAuth());
    }

    public static function changePassword(array $input): array
    {
        $user=Auth::requireAuth();
        self::limit('password',(string)$user['id'],10);
        $new=self::newPassword($input,'new_password');
        if ($new!==self::value($input,'confirm_password') || !Auth::verifyPassword(self::value($input,'current_password',1024),$user['hashed_password'])) {
            throw new AccountProblem('رمز فعلی و تکرار رمز تازه را بررسی کنید.',422);
        }
        $newHash=Auth::hashPassword($new);
        $changed=DB::update('users',['hashed_password'=>$newHash,'must_change_password'=>0,'updated_at'=>date('Y-m-d H:i:s')],
            'id=:id AND hashed_password=:previous',['id'=>$user['id'],'previous'=>$user['hashed_password']]);
        if (!$changed) throw new AccountProblem('ابتدا دوباره وارد حساب شوید.',409);
        $user['hashed_password']=$newHash;
        Auth::establish($user);
        return ['message'=>'رمز تازه ذخیره شد.'];
    }
}
