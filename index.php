<?php
declare(strict_types=1);
session_start();
require __DIR__.'/config/database.php';
require __DIR__.'/config/helpers.php';

$action = $_GET['action'] ?? 'home';
$user = current_user();
$projectId = (int)($_GET['project'] ?? 0);
$flash = $_SESSION['flash'] ?? null; unset($_SESSION['flash']);

function go(string $url): never { header('Location: '.$url); exit; }
function notice(string $message, string $type='success'): void { $_SESSION['flash']=['message'=>$message,'type'=>$type]; }
function require_login(): array { $u=current_user(); if(!$u) go('?action=login'); return $u; }
function project_member(PDO $pdo,int $projectId,int $userId): ?array {
 $q=$pdo->prepare("SELECT pm.*,p.name AS project_name,p.owner_id,p.join_code,p.join_mode FROM project_members pm JOIN projects p ON p.id=pm.project_id WHERE pm.project_id=? AND pm.user_id=? AND pm.status='active' AND p.deleted_at IS NULL");
 $q->execute([$projectId,$userId]); return $q->fetch() ?: null;
}
function can_manage_project(array $membership): bool { return in_array($membership['role'],['owner','manager'],true); }
function log_activity(PDO $pdo,int $projectId,int $userId,string $message): void {
 $q=$pdo->prepare("INSERT INTO activities(project_id,user_id,message) VALUES(?,?,?)");$q->execute([$projectId,$userId,$message]);
}
function render_header(string $title,?array $user,bool $project=false): void {
 $name=$user['name']??'Guest';
 echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#393022"><title>'.e($title).' · LuxoTask</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet"><script src="https://unpkg.com/lucide@latest"></script><link rel="stylesheet" href="assets/style.css"></head><body>';
}
function render_sidebar(array $user,string $active='dashboard',?array $project=null): void {
 echo '<aside class="sidebar" id="sidebar"><a class="brand" href="?"><span class="brand-mark"><i data-lucide="layers-3"></i></span><span>LuxoTask<small>TEAM WORKSPACE</small></span></a>';
 if($project){echo '<div class="side-project"><small>PROJECT WORKSPACE</small><b>'.e($project['name']).'</b><span>'.e(ucfirst($project['role'])).'</span></div><nav class="side-nav"><label>PROJECT MENU</label>';
 $items=['overview'=>'layout-dashboard','tasks'=>'list-checks','kanban'=>'columns-3','members'=>'users','calendar'=>'calendar-days','reports'=>'chart-no-axes-combined','activity'=>'history','project-settings'=>'settings'];
 foreach($items as $k=>$ic) echo '<a class="'.($active===$k?'active':'').'" href="?action='.$k.'&project='.$project['id'].'"><i data-lucide="'.$ic.'"></i>'.ucwords(str_replace('-',' ',$k==='project-settings'?'Settings':$k)).'</a>';
 echo '</nav><a class="back-link" href="?action=projects"><i data-lucide="arrow-left"></i> Semua Proyek</a>';
 } else {echo '<div class="side-user"><span class="avatar">'.e(initials($user['name'])).'</span><span><b>'.e($user['name']).'</b><small>'.e(ucfirst($user['system_role'])).'</small></span></div><nav class="side-nav"><label>WORKSPACE</label>';
 $items=['dashboard'=>'layout-dashboard','projects'=>'folder-kanban','my-tasks'=>'list-checks','notifications'=>'bell','profile'=>'user-round'];
 foreach($items as $k=>$ic) echo '<a class="'.($active===$k?'active':'').'" href="?action='.$k.'"><i data-lucide="'.$ic.'"></i>'.ucwords(str_replace('-',' ',$k)).'</a>';
 if($user['system_role']==='admin'){echo '<label>ADMINISTRATION</label><a class="'.($active==='admin'?'active':'').'" href="?action=admin"><i data-lucide="shield-check"></i>Admin Dashboard</a>';}
 echo '</nav>'; }
 echo '<div class="sidebar-bottom"><div class="side-tip"><i data-lucide="sparkles"></i><b>Work better, together.</b><small>Atur pekerjaan tim dalam satu workspace.</small></div><a href="?action=logout" class="logout"><i data-lucide="log-out"></i>Keluar</a></div></aside>';
}
function layout_start(string $title,array $user,string $active='dashboard',?array $project=null): void {
 render_header($title,$user,$project!==null); render_sidebar($user,$active,$project);
 echo '<main class="main"><header class="topbar"><button class="mobile-menu" id="menuBtn"><i data-lucide="menu"></i></button><div class="crumb">Workspace <span>/</span> '.e($title).'</div><div class="top-actions"><a class="top-icon" href="?action=notifications"><i data-lucide="bell"></i></a><div class="user-chip"><span class="avatar">'.e(initials($user['name'])).'</span><span>'.e($user['name']).'</span></div></div></header><section class="content">';
}
function layout_end(): void { echo '</section></main><div id="toast" class="toast"></div><script src="assets/app.js"></script></body></html>'; }
function task_form_options(PDO $pdo,int $projectId,?int $selected=null): string {
 $q=$pdo->prepare("SELECT u.id,u.name FROM project_members pm JOIN users u ON u.id=pm.user_id WHERE pm.project_id=? AND pm.status='active' ORDER BY u.name");$q->execute([$projectId]);
 $out='<option value="">Belum ditentukan</option>';foreach($q->fetchAll() as $m)$out.='<option value="'.$m['id'].'" '.($selected===(int)$m['id']?'selected':'').'>'.e($m['name']).'</option>';return $out;
}
function get_project(PDO $pdo,int $id,int $uid): array {
 $q=$pdo->prepare("SELECT p.*,pm.role FROM projects p JOIN project_members pm ON pm.project_id=p.id AND pm.user_id=? AND pm.status='active' WHERE p.id=? AND p.deleted_at IS NULL");$q->execute([$uid,$id]);$p=$q->fetch();if(!$p){http_response_code(403);exit('Akses proyek ditolak.');}return $p;
}

if($action==='logout'){session_destroy();go('?action=login');}
if($action==='register' && $_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$name=trim($_POST['name']??'');$email=strtolower(trim($_POST['email']??''));$pass=$_POST['password']??'';
 if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<8){notice('Lengkapi data. Password minimal 8 karakter.','error');go('?action=register');}
 try{$pdo->beginTransaction();$q=$pdo->prepare("INSERT INTO users(name,email,password_hash,system_role) VALUES(?,?,?,'user')");$q->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT)]);$uid=(int)$pdo->lastInsertId();$pdo->commit();session_regenerate_id(true);$_SESSION['user_id']=$uid;go('?action=dashboard');}
 catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();notice('Email sudah digunakan atau registrasi gagal.','error');go('?action=register');}
}
if($action==='login' && $_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$email=strtolower(trim($_POST['email']??''));$pass=$_POST['password']??'';$q=$pdo->prepare("SELECT * FROM users WHERE email=? AND status='active'");$q->execute([$email]);$u=$q->fetch();
 if($u&&password_verify($pass,$u['password_hash'])){session_regenerate_id(true);$_SESSION['user_id']=$u['id'];$pdo->prepare("UPDATE users SET last_login=NOW() WHERE id=?")->execute([$u['id']]);go($u['system_role']==='admin'?'?action=admin':'?action=dashboard');}
 notice('Email atau password tidak sesuai.','error');go('?action=login');
}
if(!$user && !in_array($action,['login','register','home'],true))go('?action=login');

if(in_array($action,['home','login','register'],true)){
 if($user)go($user['system_role']==='admin'?'?action=admin':'?action=dashboard');
 render_header('Selamat Datang',null);
 echo '<main class="auth-shell"><div class="auth-brand"><span class="brand-mark"><i data-lucide="layers-3"></i></span><b>LuxoTask</b><small>TEAM PROJECT MANAGEMENT</small></div><div class="auth-grid"><div class="auth-copy"><span class="eyebrow">WORK BETTER, TOGETHER</span><h1>Semua proyek tim,<br><em>lebih terarah.</em></h1><p>Kelola proyek, bagikan tanggung jawab, pantau progres, dan selesaikan pekerjaan bersama dalam satu workspace.</p><div class="feature-pills"><span><i data-lucide="folder-kanban"></i> Multi-project</span><span><i data-lucide="users"></i> Team collaboration</span><span><i data-lucide="shield-check"></i> Access control</span></div></div><div class="auth-card">';
 if($action==='register'){echo '<h2>Buat akun baru</h2><p>Daftar gratis dan mulai kelola proyek tim.</p><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><label>Nama lengkap<input name="name" required maxlength="100" placeholder="Nama kamu"></label><label>Email<input type="email" name="email" required placeholder="nama@email.com"></label><label>Password<input type="password" name="password" required minlength="8" placeholder="Minimal 8 karakter"></label><button class="btn primary full">Buat Akun <i data-lucide="arrow-right"></i></button></form><div class="auth-foot">Sudah punya akun? <a href="?action=login">Login</a></div>';}
 else{echo '<h2>Selamat datang kembali</h2><p>Masuk untuk melanjutkan pekerjaan tim.</p><form method="post"><input type="hidden" name="csrf" value="'.csrf_token().'"><label>Email<input type="email" name="email" required placeholder="nama@email.com"></label><label>Password<input type="password" name="password" required placeholder="Password akun"></label><button class="btn primary full">Masuk ke Workspace <i data-lucide="arrow-right"></i></button></form><div class="auth-foot">Belum punya akun? <a href="?action=register">Daftar sekarang</a></div>';}
 if($flash)echo '<div class="inline-flash '.e($flash['type']).'">'.e($flash['message']).'</div>';
 echo '</div></div><footer>© '.date('Y').' LuxoTask · Team Project Management System</footer></main>';layout_end();exit;
}

$user=require_login();$uid=(int)$user['id'];

if($action==='create-project' && $_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$name=trim($_POST['name']??'');$desc=trim($_POST['description']??'');$mode=$_POST['join_mode']==='instant'?'instant':'approval';
 if($name===''){notice('Nama proyek wajib diisi.','error');go('?action=projects');}
 $code=strtoupper(substr(bin2hex(random_bytes(5)),0,8));
 $pdo->beginTransaction();$q=$pdo->prepare("INSERT INTO projects(name,description,owner_id,join_code,join_mode) VALUES(?,?,?,?,?)");$q->execute([$name,$desc,$uid,$code,$mode]);$pid=(int)$pdo->lastInsertId();$pdo->prepare("INSERT INTO project_members(project_id,user_id,role,status) VALUES(?,?,'owner','active')")->execute([$pid,$uid]);log_activity($pdo,$pid,$uid,'membuat proyek '.$name);$pdo->commit();notice('Proyek berhasil dibuat. Kode bergabung: '.$code);go('?action=projects');
}
if($action==='join-project' && $_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$code=strtoupper(trim($_POST['code']??''));$q=$pdo->prepare("SELECT * FROM projects WHERE join_code=? AND deleted_at IS NULL");$q->execute([$code]);$p=$q->fetch();
 if(!$p){notice('Kode proyek tidak ditemukan.','error');go('?action=projects');}
 $q=$pdo->prepare("SELECT id FROM project_members WHERE project_id=? AND user_id=? AND status='active'");$q->execute([$p['id'],$uid]);if($q->fetch()){notice('Kamu sudah menjadi anggota proyek.','error');go('?action=projects');}
 if($p['join_mode']==='instant'){$pdo->prepare("INSERT INTO project_members(project_id,user_id,role,status) VALUES(?,?,'member','active') ON DUPLICATE KEY UPDATE status='active'")->execute([$p['id'],$uid]);log_activity($pdo,(int)$p['id'],$uid,'bergabung ke proyek');notice('Berhasil bergabung ke proyek.');}
 else{$pdo->prepare("INSERT INTO project_join_requests(project_id,user_id,status) VALUES(?,?,'pending') ON DUPLICATE KEY UPDATE status='pending'")->execute([$p['id'],$uid]);$owner=(int)$p['owner_id'];$pdo->prepare("INSERT INTO notifications(user_id,title,body,link) VALUES(?,?,?,?)")->execute([$owner,'Permintaan bergabung',$user['name'].' ingin bergabung ke '.$p['name'],'?action=members&project='.$p['id']]);notice('Permintaan bergabung dikirim kepada Owner.');}
 go('?action=projects');
}
if($action==='approve-join' && $_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$pid=(int)$_POST['project_id'];$target=(int)$_POST['user_id'];$p=get_project($pdo,$pid,$uid);if(!can_manage_project($p))exit('Tidak memiliki izin.');
 $pdo->prepare("UPDATE project_join_requests SET status='approved' WHERE project_id=? AND user_id=? AND status='pending'")->execute([$pid,$target]);$pdo->prepare("INSERT INTO project_members(project_id,user_id,role,status) VALUES(?,?,'member','active') ON DUPLICATE KEY UPDATE status='active'")->execute([$pid,$target]);$pdo->prepare("INSERT INTO notifications(user_id,title,body,link) VALUES(?,?,?,?)")->execute([$target,'Permintaan disetujui','Kamu sekarang menjadi anggota '.$p['project_name'],'?action=overview&project='.$pid]);log_activity($pdo,$pid,$uid,'menyetujui anggota baru');notice('Permintaan disetujui.');go('?action=members&project='.$pid);
}

if($action==='admin'){
 if($user['system_role']!=='admin'){http_response_code(403);exit('Akses admin ditolak.');}
 layout_start('Admin Dashboard',$user,'admin');
 $users=(int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();$projects=(int)$pdo->query("SELECT COUNT(*) FROM projects WHERE deleted_at IS NULL")->fetchColumn();$tasks=(int)$pdo->query("SELECT COUNT(*) FROM tasks")->fetchColumn();
 echo '<div class="page-heading"><div><span class="eyebrow">SYSTEM OVERVIEW</span><h1>Admin Dashboard</h1><p>Kelola akun dan pantau penggunaan sistem. Isi proyek privat tidak ditampilkan.</p></div></div><div class="stats-grid"><article class="stat"><span>Total pengguna</span><b>'.$users.'</b><i data-lucide="users"></i></article><article class="stat"><span>Total proyek</span><b>'.$projects.'</b><i data-lucide="folder-kanban"></i></article><article class="stat"><span>Total tugas</span><b>'.$tasks.'</b><i data-lucide="list-checks"></i></article></div><div class="panel"><h3>Pengguna terbaru</h3><div class="table-wrap"><table><tr><th>Nama</th><th>Email</th><th>Status</th><th>Bergabung</th></tr>';
 foreach($pdo->query("SELECT name,email,status,created_at FROM users ORDER BY id DESC LIMIT 20") as $u)echo '<tr><td>'.e($u['name']).'</td><td>'.e($u['email']).'</td><td>'.e($u['status']).'</td><td>'.e(date('d M Y',strtotime($u['created_at']))).'</td></tr>';
 echo '</table></div></div>';layout_end();exit;
}

if($action==='projects'||$action==='dashboard'){
 layout_start($action==='projects'?'Proyek Saya':'Dashboard',$user,$action);
 $q=$pdo->prepare("SELECT p.*,pm.role,(SELECT COUNT(*) FROM project_members x WHERE x.project_id=p.id AND x.status='active') AS member_count,(SELECT COUNT(*) FROM tasks t WHERE t.project_id=p.id) AS task_count FROM projects p JOIN project_members pm ON pm.project_id=p.id AND pm.user_id=? AND pm.status='active' WHERE p.deleted_at IS NULL ORDER BY p.updated_at DESC");$q->execute([$uid]);$projects=$q->fetchAll();
 if($action==='dashboard'){
  $myTasks=$pdo->prepare("SELECT t.*,p.name project_name FROM tasks t JOIN projects p ON p.id=t.project_id JOIN project_members pm ON pm.project_id=p.id AND pm.user_id=? AND pm.status='active' WHERE t.assignee_id=? ORDER BY t.deadline IS NULL,t.deadline LIMIT 6");$myTasks->execute([$uid,$uid]);$rows=$myTasks->fetchAll();
  echo '<div class="page-heading"><div><span class="eyebrow">YOUR WORKSPACE</span><h1>Selamat datang, '.e($user['name']).'</h1><p>Berikut ringkasan proyek dan pekerjaan yang sedang kamu ikuti.</p></div><a class="btn primary" href="?action=projects"><i data-lucide="folder-plus"></i> Kelola Proyek</a></div><div class="stats-grid"><article class="stat"><span>Proyek diikuti</span><b>'.count($projects).'</b><i data-lucide="folders"></i></article><article class="stat"><span>Tugas saya</span><b>'.count($rows).'</b><i data-lucide="list-checks"></i></article><article class="stat"><span>Proyek dimiliki</span><b>'.count(array_filter($projects,fn($p)=>$p['role']==='owner')).'</b><i data-lucide="crown"></i></article></div><div class="section-title"><h2>Proyek Terbaru</h2><a href="?action=projects">Lihat semua</a></div>';
  echo project_cards($projects);
  echo '<div class="section-title"><h2>Tugas Saya</h2></div><div class="panel table-wrap"><table><tr><th>Tugas</th><th>Proyek</th><th>Status</th><th>Deadline</th></tr>';
  foreach($rows as $t)echo '<tr><td>'.e($t['title']).'</td><td>'.e($t['project_name']).'</td><td><span class="badge">'.e(status_name($t['status'])).'</span></td><td>'.e($t['deadline']?date('d M Y',strtotime($t['deadline'])):'—').'</td></tr>';
  echo '</table></div>';
 }else{
  echo '<div class="page-heading"><div><span class="eyebrow">PROJECT SPACE</span><h1>Proyek Saya</h1><p>Proyek yang kamu miliki atau ikuti akan muncul di sini.</p></div><button class="btn primary" data-modal="createProject"><i data-lucide="plus"></i> Buat Proyek</button></div><div class="join-bar"><form method="post" action="?action=join-project"><input type="hidden" name="csrf" value="'.csrf_token().'"><i data-lucide="key-round"></i><input name="code" required placeholder="Masukkan kode bergabung proyek"><button class="btn outline">Gabung Proyek</button></form></div>'.project_cards($projects);
  echo '<div class="modal" id="createProject"><div class="modal-card"><button class="modal-x" data-close>×</button><h2>Buat Proyek Baru</h2><p>Setelah dibuat, kamu otomatis menjadi Project Owner.</p><form method="post" action="?action=create-project"><input type="hidden" name="csrf" value="'.csrf_token().'"><label>Nama proyek<input name="name" required maxlength="120" placeholder="Contoh: Website Company Profile"></label><label>Deskripsi<textarea name="description" rows="3"></textarea></label><label>Aturan bergabung<select name="join_mode"><option value="approval">Perlu persetujuan Owner</option><option value="instant">Langsung bergabung dengan kode</option></select></label><button class="btn primary full">Buat Proyek</button></form></div></div>';
 }
 layout_end();exit;
}
if($action==='my-tasks'){
 layout_start('Tugas Saya',$user,'my-tasks');$q=$pdo->prepare("SELECT t.*,p.name project_name FROM tasks t JOIN projects p ON p.id=t.project_id JOIN project_members pm ON pm.project_id=p.id AND pm.user_id=? AND pm.status='active' WHERE t.assignee_id=? ORDER BY t.deadline");$q->execute([$uid,$uid]);echo '<div class="page-heading"><div><span class="eyebrow">PERSONAL TASKS</span><h1>Tugas Saya</h1><p>Semua tugas yang menjadi tanggung jawabmu.</p></div></div><div class="panel table-wrap"><table><tr><th>Tugas</th><th>Proyek</th><th>Status</th><th>Prioritas</th><th>Deadline</th></tr>';foreach($q as $t)echo '<tr><td>'.e($t['title']).'</td><td>'.e($t['project_name']).'</td><td>'.e(status_name($t['status'])).'</td><td>'.e($t['priority']).'</td><td>'.e($t['deadline']??'—').'</td></tr>';echo '</table></div>';layout_end();exit;
}
if($action==='notifications'){
 layout_start('Notifikasi',$user,'notifications');$q=$pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 50");$q->execute([$uid]);echo '<div class="page-heading"><div><span class="eyebrow">UPDATES</span><h1>Notifikasi</h1><p>Informasi permintaan bergabung dan aktivitas terkait akunmu.</p></div></div><div class="panel">';foreach($q as $n)echo '<div class="activity-row"><b>'.e($n['title']).'</b><p>'.e($n['body']).'</p><small>'.e($n['created_at']).'</small></div>';echo '</div>';layout_end();exit;
}
if($action==='profile'){
 layout_start('Profil',$user,'profile');echo '<div class="page-heading"><div><span class="eyebrow">ACCOUNT</span><h1>Profil Saya</h1></div></div><div class="panel narrow"><form method="post" action="?action=save-profile"><input type="hidden" name="csrf" value="'.csrf_token().'"><label>Nama<input name="name" required value="'.e($user['name']).'"></label><label>Email<input value="'.e($user['email']).'" disabled></label><label>Password baru<input type="password" name="password" minlength="8" placeholder="Kosongkan jika tidak diubah"></label><button class="btn primary">Simpan Profil</button></form></div>';layout_end();exit;
}
if($action==='save-profile'&&$_SERVER['REQUEST_METHOD']==='POST'){
 csrf_check();$name=trim($_POST['name']??'');$pass=$_POST['password']??'';if($pass!=='')$pdo->prepare("UPDATE users SET name=?,password_hash=? WHERE id=?")->execute([$name,password_hash($pass,PASSWORD_DEFAULT),$uid]);else $pdo->prepare("UPDATE users SET name=? WHERE id=?")->execute([$name,$uid]);notice('Profil diperbarui.');go('?action=profile');
}
if(str_starts_with($action,'') && isset($_GET['project']) && in_array($action,['overview','tasks','kanban','members','calendar','reports','activity','project-settings','save-task','delete-task','update-status','approve-join'],true)){
 $p=get_project($pdo,$projectId,$uid);$canManage=can_manage_project($p);
 if($action==='save-task'&&$_SERVER['REQUEST_METHOD']==='POST'){
  csrf_check();$id=(int)($_POST['id']??0);$title=trim($_POST['title']??'');$assignee=(int)($_POST['assignee_id']??0);$status=$_POST['status']??'todo';$priority=$_POST['priority']??'medium';
  if(!$title){notice('Judul tugas wajib diisi.','error');go('?action=tasks&project='.$projectId);}
  $member=project_member($pdo,$projectId,$assignee);
  if($assignee && !$member){notice('Penanggung jawab harus anggota proyek.','error');go('?action=tasks&project='.$projectId);}
  if($id){$q=$pdo->prepare("SELECT * FROM tasks WHERE id=? AND project_id=?");$q->execute([$id,$projectId]);$old=$q->fetch();if(!$old||(!$canManage&&(int)$old['assignee_id']!==$uid)){http_response_code(403);exit('Tidak boleh mengedit tugas ini.');}
   if(!$canManage)$assignee=$uid;
   $pdo->prepare("UPDATE tasks SET title=?,description=?,assignee_id=?,priority=?,status=?,deadline=? WHERE id=? AND project_id=?")->execute([$title,trim($_POST['description']??''),$assignee?:null,$priority,$status,$_POST['deadline']?:null,$id,$projectId]);log_activity($pdo,$projectId,$uid,'memperbarui tugas '.$title);
  }else{if(!$canManage)$assignee=$uid;$pdo->prepare("INSERT INTO tasks(project_id,title,description,created_by,assignee_id,priority,status,deadline) VALUES(?,?,?,?,?,?,?,?)")->execute([$projectId,$title,trim($_POST['description']??''),$uid,$assignee?:null,$priority,$status,$_POST['deadline']?:null]);log_activity($pdo,$projectId,$uid,'membuat tugas '.$title);}
  notice('Tugas berhasil disimpan.');go('?action=tasks&project='.$projectId);
 }
 if($action==='delete-task'&&$_SERVER['REQUEST_METHOD']==='POST'){csrf_check();if(!$canManage){http_response_code(403);exit('Tidak memiliki izin.');}$id=(int)$_POST['id'];$pdo->prepare("DELETE FROM tasks WHERE id=? AND project_id=?")->execute([$id,$projectId]);log_activity($pdo,$projectId,$uid,'menghapus tugas');notice('Tugas dihapus.');go('?action=tasks&project='.$projectId);}
 if($action==='update-status'&&$_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$id=(int)$_POST['id'];$q=$pdo->prepare("SELECT * FROM tasks WHERE id=? AND project_id=?");$q->execute([$id,$projectId]);$t=$q->fetch();if(!$t||(!$canManage&&(int)$t['assignee_id']!==$uid)){http_response_code(403);exit('Tidak memiliki izin.');}$pdo->prepare("UPDATE tasks SET status=? WHERE id=?")->execute([$_POST['status'],$id]);log_activity($pdo,$projectId,$uid,'mengubah status tugas');go('?action=kanban&project='.$projectId);}
 layout_start(($action==='overview'?'Overview':ucwords(str_replace('-',' ',$action))),$user,$action,$p);
 $base='?project='.$projectId;
 if($action==='overview'){
  $q=$pdo->prepare("SELECT COUNT(*) total,SUM(status='done') done,SUM(status='progress') progress,SUM(deadline<CURDATE() AND status<>'done') late FROM tasks WHERE project_id=?");$q->execute([$projectId]);$s=$q->fetch();$tasks=$pdo->prepare("SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE project_id=? ORDER BY created_at DESC LIMIT 6");$tasks->execute([$projectId]);
  echo '<div class="page-heading"><div><span class="eyebrow">PROJECT OVERVIEW</span><h1>'.e($p['name']).'</h1><p>'.e($p['description']).'</p></div><a class="btn primary" href="?action=tasks&project='.$projectId.'">Kelola Tugas</a></div><div class="stats-grid"><article class="stat"><span>Total tugas</span><b>'.(int)$s['total'].'</b><i data-lucide="list-checks"></i></article><article class="stat"><span>Dalam proses</span><b>'.(int)$s['progress'].'</b><i data-lucide="clock-3"></i></article><article class="stat"><span>Selesai</span><b>'.(int)$s['done'].'</b><i data-lucide="check-circle-2"></i></article><article class="stat"><span>Terlambat</span><b>'.(int)$s['late'].'</b><i data-lucide="alert-circle"></i></article></div><div class="panel"><div class="panel-head"><h2>Tugas terbaru</h2><a href="?action=tasks&project='.$projectId.'">Lihat semua</a></div><div class="table-wrap"><table><tr><th>Tugas</th><th>Penanggung jawab</th><th>Status</th><th>Deadline</th></tr>';foreach($tasks as $t)echo '<tr><td>'.e($t['title']).'</td><td>'.e($t['assignee']??'Belum ditentukan').'</td><td>'.e(status_name($t['status'])).'</td><td>'.e($t['deadline']??'—').'</td></tr>';echo '</table></div></div>';
 }elseif($action==='tasks'){
  $q=$pdo->prepare("SELECT t.*,u.name assignee,c.name creator FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id JOIN users c ON c.id=t.created_by WHERE t.project_id=? ORDER BY t.created_at DESC");$q->execute([$projectId]);$all=$q->fetchAll();
  echo '<div class="page-heading"><div><span class="eyebrow">TASK MANAGEMENT</span><h1>Manajemen Tugas</h1><p>Buat, bagikan, dan pantau tanggung jawab proyek.</p></div><button class="btn primary" data-modal="taskModal"><i data-lucide="plus"></i> Tambah Tugas</button></div><div class="panel table-wrap"><table><tr><th>Nama tugas</th><th>Dibuat oleh</th><th>Penanggung jawab</th><th>Prioritas</th><th>Status</th><th>Deadline</th><th></th></tr>';
  foreach($all as $t){$editable=$canManage||(int)$t['assignee_id']===$uid;echo '<tr><td><b>'.e($t['title']).'</b><small class="subline">'.e($t['description']).'</small></td><td>'.e($t['creator']).'</td><td>'.e($t['assignee']??'—').'</td><td>'.e(ucfirst($t['priority'])).'</td><td>'.e(status_name($t['status'])).'</td><td>'.e($t['deadline']??'—').'</td><td>'.($editable?'<button class="text-btn" data-edit="'.$t['id'].'" data-title="'.e($t['title']).'" data-desc="'.e($t['description']).'" data-assignee="'.(int)$t['assignee_id'].'" data-priority="'.$t['priority'].'" data-status="'.$t['status'].'" data-deadline="'.$t['deadline'].'">Edit</button>':'').($canManage?'<form method="post" action="?action=delete-task&project='.$projectId.'" class="inline" onsubmit="return confirm(\'Hapus tugas ini?\')"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="id" value="'.$t['id'].'"><button class="text-btn danger">Hapus</button></form>':'').'</td></tr>';}
  echo '</table></div><div class="modal" id="taskModal"><div class="modal-card"><button class="modal-x" data-close>×</button><h2 id="taskModalTitle">Tambah Tugas</h2><form method="post" action="?action=save-task&project='.$projectId.'"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="id" id="taskId"><label>Nama tugas<input name="title" id="taskTitle" required maxlength="160"></label><label>Deskripsi<textarea name="description" id="taskDescription" rows="3"></textarea></label><label>Penanggung jawab<select name="assignee_id" id="taskAssignee">'.task_form_options($pdo,$projectId,$canManage?null:$uid).'</select></label><div class="form-row"><label>Prioritas<select name="priority" id="taskPriority"><option value="low">Rendah</option><option value="medium" selected>Sedang</option><option value="high">Tinggi</option></select></label><label>Status<select name="status" id="taskStatus"><option value="todo">To Do</option><option value="progress">In Progress</option><option value="done">Done</option></select></label></div><label>Deadline<input type="date" name="deadline" id="taskDeadline"></label><button class="btn primary full">Simpan Tugas</button></form></div></div>';
 }elseif($action==='kanban'){
  $labels=['todo'=>'To Do','progress'=>'In Progress','done'=>'Done'];echo '<div class="page-heading"><div><span class="eyebrow">WORKFLOW</span><h1>Kanban Board</h1><p>Pantau alur pekerjaan dalam proyek.</p></div><a class="btn primary" href="?action=tasks&project='.$projectId.'">Kelola Tugas</a></div><div class="kanban">';
  foreach($labels as $key=>$label){$q=$pdo->prepare("SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.project_id=? AND t.status=?");$q->execute([$projectId,$key]);echo '<div class="kanban-col"><div class="kanban-title"><b>'.$label.'</b><span>'.$q->rowCount().'</span></div>';foreach($q as $t){echo '<article class="kanban-card"><span class="priority '.e($t['priority']).'">'.e(ucfirst($t['priority'])).'</span><h3>'.e($t['title']).'</h3><small>'.e($t['assignee']??'Belum ditentukan').' · '.e($t['deadline']??'Tanpa deadline').'</small><form method="post" action="?action=update-status&project='.$projectId.'" class="move-form"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="id" value="'.$t['id'].'"><select name="status" onchange="this.form.submit()"><option value="todo" '.($key==='todo'?'selected':'').'>To Do</option><option value="progress" '.($key==='progress'?'selected':'').'>In Progress</option><option value="done" '.($key==='done'?'selected':'').'>Done</option></select></form></article>';}echo '</div>';}
  echo '</div>';
 }elseif($action==='members'){
  $q=$pdo->prepare("SELECT pm.*,u.name,u.email FROM project_members pm JOIN users u ON u.id=pm.user_id WHERE pm.project_id=? AND pm.status='active' ORDER BY FIELD(pm.role,'owner','manager','member'),u.name");$q->execute([$projectId]);echo '<div class="page-heading"><div><span class="eyebrow">TEAM</span><h1>Anggota Proyek</h1><p>Daftar anggota dan peran dalam proyek ini.</p></div><div class="code-box">Kode: <b>'.e($p['join_code']).'</b> <button class="text-btn" data-copy="'.e($p['join_code']).'">Salin</button></div></div><div class="member-grid">';foreach($q as $m)echo '<article class="member-card"><span class="avatar large">'.e(initials($m['name'])).'</span><h3>'.e($m['name']).'</h3><p>'.e($m['email']).'</p><span class="badge">'.e(ucfirst($m['role'])).'</span></article>';echo '</div>';
  if($canManage){$q=$pdo->prepare("SELECT r.*,u.name,u.email FROM project_join_requests r JOIN users u ON u.id=r.user_id WHERE r.project_id=? AND r.status='pending'");$q->execute([$projectId]);echo '<div class="panel"><h2>Permintaan Bergabung</h2>';foreach($q as $r)echo '<div class="activity-row"><b>'.e($r['name']).'</b><small>'.e($r['email']).'</small><form method="post" action="?action=approve-join&project='.$projectId.'"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="project_id" value="'.$projectId.'"><input type="hidden" name="user_id" value="'.$r['user_id'].'"><button class="btn small primary">Setujui</button></form></div>';echo '</div>';}
 }elseif($action==='reports'){
  $q=$pdo->prepare("SELECT status,COUNT(*) total FROM tasks WHERE project_id=? GROUP BY status");$q->execute([$projectId]);$counts=['todo'=>0,'progress'=>0,'done'=>0];foreach($q as $r)$counts[$r['status']]=(int)$r['total'];$total=array_sum($counts);echo '<div class="page-heading"><div><span class="eyebrow">PROJECT INSIGHTS</span><h1>Laporan Proyek</h1><p>Ringkasan pekerjaan berdasarkan status.</p></div></div><div class="stats-grid"><article class="stat"><span>Total tugas</span><b>'.$total.'</b></article><article class="stat"><span>To Do</span><b>'.$counts['todo'].'</b></article><article class="stat"><span>In Progress</span><b>'.$counts['progress'].'</b></article><article class="stat"><span>Done</span><b>'.$counts['done'].'</b></article></div><div class="panel"><h2>Penyelesaian proyek</h2><div class="report-progress"><span style="width:'.($total?round($counts['done']/$total*100):0).'%"></span></div><b>'.($total?round($counts['done']/$total*100):0).'% selesai</b></div>';
 }elseif($action==='calendar'){
  $month=$_GET['month']??date('Y-m');$start=$month.'-01';$q=$pdo->prepare("SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.project_id=? AND t.deadline BETWEEN ? AND LAST_DAY(?) ORDER BY t.deadline");$q->execute([$projectId,$start,$start]);echo '<div class="page-heading"><div><span class="eyebrow">SCHEDULE</span><h1>Kalender Deadline</h1><p>Daftar tenggat tugas bulan '.e(date('F Y',strtotime($start))).'.</p></div><form><input type="hidden" name="action" value="calendar"><input type="hidden" name="project" value="'.$projectId.'"><input type="month" name="month" value="'.e($month).'" onchange="this.form.submit()"></form></div><div class="panel table-wrap"><table><tr><th>Tanggal</th><th>Tugas</th><th>Penanggung jawab</th><th>Status</th></tr>';foreach($q as $t)echo '<tr><td>'.e(date('d M Y',strtotime($t['deadline']))).'</td><td>'.e($t['title']).'</td><td>'.e($t['assignee']??'—').'</td><td>'.e(status_name($t['status'])).'</td></tr>';echo '</table></div>';
 }elseif($action==='activity'){
  $q=$pdo->prepare("SELECT a.*,u.name FROM activities a JOIN users u ON u.id=a.user_id WHERE a.project_id=? ORDER BY a.created_at DESC LIMIT 100");$q->execute([$projectId]);echo '<div class="page-heading"><div><span class="eyebrow">PROJECT HISTORY</span><h1>Activity Log</h1><p>Riwayat aktivitas anggota proyek.</p></div></div><div class="panel">';foreach($q as $a)echo '<div class="activity-row"><b>'.e($a['name']).'</b> '.e($a['message']).'<small>'.e($a['created_at']).'</small></div>';echo '</div>';
 }elseif($action==='project-settings'){
  if(!$canManage){http_response_code(403);exit('Akses ditolak.');}
  echo '<div class="page-heading"><div><span class="eyebrow">PROJECT SETTINGS</span><h1>Pengaturan Proyek</h1><p>Pengaturan sederhana untuk proyek ini.</p></div></div><div class="panel narrow"><form method="post" action="?action=update-project"><input type="hidden" name="csrf" value="'.csrf_token().'"><input type="hidden" name="project_id" value="'.$projectId.'"><label>Nama proyek<input name="name" value="'.e($p['name']).'" required></label><label>Deskripsi<textarea name="description">'.e($p['description']).'</textarea></label><label>Mode bergabung<select name="join_mode"><option value="approval" '.($p['join_mode']==='approval'?'selected':'').'>Perlu persetujuan</option><option value="instant" '.($p['join_mode']==='instant'?'selected':'').'>Langsung dengan kode</option></select></label><button class="btn primary">Simpan Perubahan</button></form></div>';
 }
 layout_end();exit;
}
if($action==='update-project'&&$_SERVER['REQUEST_METHOD']==='POST'){csrf_check();$pid=(int)$_POST['project_id'];$p=get_project($pdo,$pid,$uid);if(!can_manage_project($p))exit('Akses ditolak');$pdo->prepare("UPDATE projects SET name=?,description=?,join_mode=? WHERE id=?")->execute([trim($_POST['name']),trim($_POST['description']),$_POST['join_mode']==='instant'?'instant':'approval',$pid]);log_activity($pdo,$pid,$uid,'mengubah pengaturan proyek');notice('Pengaturan proyek disimpan.');go('?action=project-settings&project='.$pid);}
http_response_code(404);echo 'Halaman tidak ditemukan.';

function project_cards(array $projects): string {
 if(!$projects)return '<div class="empty-state"><i data-lucide="folder-open"></i><h3>Belum ada proyek</h3><p>Buat proyek baru atau gabung menggunakan kode dari teman tim.</p></div>';
 $html='<div class="project-grid">';foreach($projects as $p){$html.='<a class="project-card" href="?action=overview&project='.$p['id'].'"><div class="project-card-top"><span class="project-symbol"><i data-lucide="folder-kanban"></i></span><span class="badge">'.e(ucfirst($p['role'])).'</span></div><h3>'.e($p['name']).'</h3><p>'.e($p['description']).'</p><div class="project-meta"><span><i data-lucide="users"></i> '.(int)$p['member_count'].' anggota</span><span><i data-lucide="list-checks"></i> '.(int)$p['task_count'].' tugas</span></div></a>'; }return $html.'</div>';
}
