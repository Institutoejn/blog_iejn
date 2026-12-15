<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

require_once __DIR__.'/vendor/PHPMailer/src/Exception.php';
require_once __DIR__.'/vendor/PHPMailer/src/SMTP.php';
require_once __DIR__.'/vendor/PHPMailer/src/PHPMailer.php';

/** Observa somente estados/códigos. Nenhuma credencial, contato ou conteúdo é registrado. */
class EjnObservedSMTP extends SMTP {
    public bool $dataStarted=false;
    public bool $dataAccepted=false;
    public array $dataFailure=[];
    public array $recipientFailure=[];
    public bool $authFailed=false;
    public function authenticate($username,$password,$authtype=null,$OAuth=null) {
        $ok=parent::authenticate($username,$password,$authtype,$OAuth);
        if(!$ok)$this->authFailed=true;
        return $ok;
    }
    public function data($message) {
        $this->dataStarted=true;
        $ok=parent::data($message);
        $this->dataAccepted=$ok;
        if(!$ok)$this->dataFailure=$this->getError();
        return $ok;
    }
    public function recipient($address,$dsn='') {
        $ok=parent::recipient($address,$dsn);
        if(!$ok)$this->recipientFailure=$this->getError();
        return $ok;
    }
}

class EjnHostingerSMTP implements EjnEmailProvider,EjnRateLimitedProvider {
    public function __construct(private array $settings) {
        if(empty($this->settings['password'])&&!empty($settings['password_file']))$this->settings['password']=r_read_private_secret($settings['password_file']);
    }
    public function name(): string {return 'Hostinger Mail — envio por SMTP';}
    public function ready(): bool {
        $c=$this->settings;
        if(!($c['enabled'] ?? false)||!($c['plan_limit_confirmed'] ?? false)||!($c['domain_authenticated'] ?? false)||(int)($c['budget_24h'] ?? 0)<1)return false;
        if(($c['host'] ?? '')!=='smtp.hostinger.com'||!in_array([(int)($c['port'] ?? 0),$c['encryption'] ?? ''],[[465,'ssl'],[587,'tls']],true))return false;
        if(!function_exists('ctype_alnum')||!extension_loaded('openssl')||r_setting('schema')!=='2')return false;
        if(!is_string($c['password'] ?? null)||$c['password']===''||str_contains($c['password'],'PREENCHA')||str_contains($c['password'],'COLE_A_'))return false;
        foreach(['username','from_email','reply_to'] as $field)if(!filter_var($c[$field] ?? '',FILTER_VALIDATE_EMAIL))return false;
        return ($c['username'] ?? '')===($c['from_email'] ?? '') && !preg_match('/[\r\n]/',$c['from_name'] ?? '');
    }
    public function reserveSend(): ?string {
        return r_reserve_provider_budget('hostinger:'.strtolower($this->settings['username']),(int)$this->settings['budget_24h']);
    }
    /** Login recusado não manda e-mail: devolve a vaga reservada no limite diário. */
    public function releaseSend(): void {r_release_provider_budget('hostinger:'.strtolower($this->settings['username']));}
    protected function mailer(): PHPMailer {return new PHPMailer(true);}
    protected function smtp(): EjnObservedSMTP {return new EjnObservedSMTP();}
    public static function classifyFailure(bool $dataStarted,array $error,array $recipientError=[]): array {
        $code=(int)($error['smtp_code'] ?? $recipientError['smtp_code'] ?? 0);
        $enhanced=(string)($recipientError['smtp_code_ex'] ?? '');
        if(in_array($enhanced,['5.1.1','5.1.2','5.1.3','5.1.6'],true))return ['status'=>'failed','code'=>'smtp_recipient_invalid','permanent_contact_failure'=>true];
        if($code>=400&&$code<500)return ['status'=>'retry','code'=>'smtp_rejected_'.$code];
        if($code>=500&&$code<600)return ['status'=>'failed','code'=>'smtp_rejected_'.$code];
        return $dataStarted?['status'=>'unknown','code'=>'smtp_data_uncertain']:['status'=>'retry','code'=>'smtp_not_accepted'];
    }
    public function send(string $recipient,array $message): array {
        if(!$this->ready())return ['status'=>'failed','code'=>'smtp_not_configured'];
        $c=$this->settings;$mail=$this->mailer();$smtp=$this->smtp();
        try {
            r_email($recipient);
            if(!preg_match('/^[a-f0-9]{64}$/D',$message['key'] ?? ''))throw new InvalidArgumentException('Chave de envio inválida.');
            $mail->setSMTPInstance($smtp);$mail->isSMTP();$mail->Host=$c['host'];$mail->SMTPAuth=true;
            $mail->Username=$c['username'];$mail->Password=$c['password'];$mail->Port=(int)$c['port'];
            $mail->SMTPSecure=$c['encryption']==='ssl'?PHPMailer::ENCRYPTION_SMTPS:PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPOptions=['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'allow_self_signed'=>false]];
            $mail->SMTPDebug=0;$mail->Timeout=15;$smtp->Timelimit=20;$mail->CharSet='UTF-8';$mail->XMailer='';
            $mail->setFrom($c['from_email'],$c['from_name']);$mail->addReplyTo($c['reply_to']);$mail->addAddress($recipient);
            $mail->Subject=$message['subject'];$mail->isHTML(true);$mail->Body=$message['html'];$mail->AltBody=$message['text'];
            $mail->MessageID='<'.$message['key'].'@'.substr(strrchr($c['from_email'],'@'),1).'>';
            foreach($message['headers'] ?? [] as $name=>$value){
                if(!in_array($name,['List-Unsubscribe','List-Unsubscribe-Post'],true))continue;
                if($name==='List-Unsubscribe-Post'&&!($c['one_click_dkim_verified'] ?? false))continue;
                if(preg_match('/[\r\n]/',$value))throw new InvalidArgumentException('Cabeçalho inválido.');
                $mail->addCustomHeader($name,$value);
            }
            $mail->send();
            return ['status'=>'accepted','id'=>$mail->getLastMessageID(),'code'=>'smtp_accepted'];
        }catch(Throwable $error){
            if($smtp->dataAccepted)return ['status'=>'accepted','id'=>$mail->getLastMessageID(),'code'=>'smtp_accepted'];
            if($error instanceof InvalidArgumentException)return ['status'=>'failed','code'=>'smtp_invalid_message'];
            // Senha da caixa recusada: problema de configuração, não do leitor nem da mensagem.
            // O envio espera a senha ser corrigida em vez de virar falha definitiva.
            if($smtp->authFailed&&!$smtp->dataStarted)return ['status'=>'retry','code'=>'smtp_auth_failed','config_failure'=>true];
            $failure=$smtp->dataFailure ?: $smtp->getError();
            return self::classifyFailure($smtp->dataStarted,$failure,$smtp->recipientFailure);
        }finally{$mail->smtpClose();}
    }
    /** SMTP puro não autentica retornos HTTP nem comprova entrega final. */
    public function webhook(string $body,array $headers): ?array {return null;}
}
