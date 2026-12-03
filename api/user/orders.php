<?php
declare(strict_types=1);
require_once __DIR__ . '/../../core/bootstrap.php';
init_secure_session(); api_only_method('GET');
if (empty($_SESSION['user_id'])) json_response(['success'=>false,'message'=>'Vui lòng đăng nhập để xem lịch sử đơn hàng.'],401);
try {
    $pdo=getDBConnection(); $uid=(int)$_SESSION['user_id'];
    $st=$pdo->prepare("SELECT id,order_code,receiver_name,receiver_phone,receiver_address,city,delivery_date,delivery_time_slot,card_message,ribbon_message,voucher_code,subtotal,shipping_fee,discount_amount,total_amount,paid_amount,payment_method,payment_status,payment_confirmed_at,payment_expires_at,order_status,photo_proof,created_at FROM orders WHERE user_id=:uid ORDER BY id DESC");
    $st->execute([':uid'=>$uid]); $orders=$st->fetchAll();
    if(!empty($orders)){
        $ids=array_column($orders,'id'); $ph=implode(',',array_fill(0,count($ids),'?'));
        $it=$pdo->prepare("SELECT order_id,product_id,variant_id,product_name,variant_name,variant_sku,product_sku,unit_price,quantity,total_price,customization_json FROM order_items WHERE order_id IN ($ph)");
        $it->execute($ids); $by=[]; foreach($it->fetchAll() as $r){ $by[$r['order_id']][]=$r; }
        $pst=$pdo->prepare("SELECT id,order_id,payment_code,payment_method,provider,amount,refunded_amount,status,provider_transaction_id,transaction_reference,payment_url,qr_image_url,paid_at,expired_at,needs_reconciliation FROM payments WHERE order_id IN ($ph) ORDER BY id DESC");
        $pst->execute($ids); $payBy=[];
        foreach($pst->fetchAll() as $pr){ if(!isset($payBy[$pr['order_id']])) $payBy[$pr['order_id']]=$pr; }
        foreach($orders as &$o){
            $o['items']=$by[$o['id']]??[];
            $o['payment']=$payBy[$o['id']]??null;
        }
    }
    json_response(['success'=>true,'count'=>count($orders),'data'=>$orders]);
} catch (Throwable $e){ error_log('[User Orders] '.$e->getMessage()); json_response(['success'=>false,'message'=>'Lỗi tải lịch sử đơn hàng.'],500);} 