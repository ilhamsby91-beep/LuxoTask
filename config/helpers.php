<?php
function e($v): string { return htmlspecialchars((string)($v??''),ENT_QUOTES,'UTF-8'); }
function initials(string $name): string { $parts=preg_split('/\s+/',trim($name));return strtoupper(substr($parts[0]??'?',0,1).(isset($parts[1])?substr($parts[1],0,1):'')); }
function status_name(string $s): string { return ['todo'=>'To Do','progress'=>'In Progress','done'=>'Done'][$s]??$s; }
function current_user(): ?array {
 global $pdo;
 if(empty($_SESSION['user_id']))return null;
 $q=$pdo->prepare("SELECT id,name,email,system_role,status FROM users WHERE id=? AND status='active'");$q->execute([$_SESSION['user_id']]);return $q->fetch()?:null;
}
function csrf_token(): string { if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));return $_SESSION['csrf']; }
function csrf_check(): void { if(!hash_equals(csrf_token(),$_POST['csrf']??'')){http_response_code(419);exit('Sesi formulir tidak valid. Muat ulang halaman.');} }
