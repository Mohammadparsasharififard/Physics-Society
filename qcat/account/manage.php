<?php
declare(strict_types=1);

function accountAdminData(array $query): array
{
    Auth::requireAdmin();
    $search=is_string($query['search']??null) ? mb_substr(trim($query['search']),0,80) : '';
    $offset=max(0, (int)($query['p']??1)-1)*25;
    $users=DB::fetchAll("SELECT id,username,full_name,is_active FROM users WHERE role='student' AND
        (full_name LIKE :term OR username LIKE :term) ORDER BY id DESC LIMIT 26 OFFSET :offset",
        ['term'=>'%'.$search.'%','offset'=>$offset]);
    return ['users'=>array_slice($users,0,25),'more'=>count($users)>25,'search'=>$search,'page'=>intdiv($offset,25)+1,
        'lessons'=>DB::fetchAll('SELECT id,title_fa,summary_fa,is_published FROM lessons ORDER BY id'),
        'materials'=>DB::fetchAll('SELECT id,title_fa,is_published FROM supplementary_materials ORDER BY id'),
        'payments'=>DB::fetchAll("SELECT id,plan_requested,amount_toman,tracking_code FROM payments WHERE status='PENDING' ORDER BY id")];
}

function accountAdminSave(array $input): void
{
    Auth::requireAdmin();
    if (($input['edit']??'')==='payment-settings') {
        accountBilling(fn()=>BillingController::adminUpdateSettings($input));
        return;
    }
    $id=filter_var($input['id']??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if (!$id) throw new AccountProblem('شناسه معتبر نیست.',422);
    $action=$input['edit']??'';
    $active=isset($input['active']) && $input['active']==='1' ? 1 : 0;
    switch ($action) {
        case 'student':
            $name=is_string($input['name']??null) ? trim($input['name']) : '';
            if ($name==='' || mb_strlen($name)>128) throw new AccountProblem('نام معتبر وارد کنید.',422);
            $count=DB::execute("UPDATE users SET full_name=:name,
                auth_revision=auth_revision+CASE WHEN is_active<>:active THEN 1 ELSE 0 END,
                is_active=:active,updated_at=:updated WHERE id=:id AND role='student'",
                ['name'=>$name,'active'=>$active,'updated'=>date('Y-m-d H:i:s'),'id'=>$id]);
            break;
        case 'reset':
            $temporary=$input['temporary_password']??'';
            if (!is_string($temporary) || mb_strlen($temporary)<10 || strlen($temporary)>72) {
                throw new AccountProblem('رمز موقت باید حداقل ۱۰ نویسه و حداکثر ۷۲ بایت باشد.',422);
            }
            $count=DB::update('users',['hashed_password'=>Auth::hashPassword($temporary),'must_change_password'=>1,
                'updated_at'=>date('Y-m-d H:i:s')],"id=:id AND role='student'",['id'=>$id]);
            break;
        case 'lesson':
            $summary=is_string($input['summary']??null) ? trim($input['summary']) : '';
            if (mb_strlen($summary)>6000) throw new AccountProblem('خلاصهٔ درس طولانی است.',422);
            $count=DB::update('lessons',['summary_fa'=>$summary,'is_published'=>$active,'updated_at'=>date('Y-m-d H:i:s')],'id=:id',['id'=>$id]);
            break;
        case 'material':
            $count=DB::update('supplementary_materials',['is_published'=>$active],'id=:id',['id'=>$id]);
            break;
        case 'approve':
            accountBilling(fn()=>BillingController::adminApprovePayment($id,$input));
            return;
        case 'reject':
            accountBilling(fn()=>BillingController::adminRejectPayment($id,$input));
            return;
        default: throw new AccountProblem('عملیات معتبر نیست.',422);
    }
    if (!$count) throw new AccountProblem('رکورد پیدا نشد.',404);
}
