<?php
declare(strict_types=1);

class EjnBrevoEmail implements EjnEmailProvider,EjnRateLimitedProvider {
    public function __construct(private array $settings) {
        if(empty($this->settings['api_key'])&&!empty($settings['api_key_file']))$this->settings['api_key']=r_read_private_secret($settings['api_key_file']);
    }
    public function name(): string {return 'Brevo — distribuição por e-mail';}
    public function ready(): bool {
        $c=$this->settings;
        if(!($c['enabled'] ?? false)||!($c['domain_authenticated'] ?? false)||!($c['account_approved'] ?? false)||!($c['per_contact_consent_enabled'] ?? false))return false;
        if(!extension_loaded('curl')||r_setting('schema')!=='2'||(int)($c['budget_24h'] ?? 0)<1||strlen($c['api_key'] ?? '')<20||str_contains($c['api_key'],'COLE_A_'))return false;
        return filter_var($c['from_email'] ?? '',FILTER_VALIDATE_EMAIL)!==false&&filter_var($c['reply_to'] ?? '',FILTER_VALIDATE_EMAIL)!==false&&!preg_match('/[\r\n]/',$c['from_name'] ?? '');
    }
    public function reserveSend(): ?string {return r_reserve_provider_budget('brevo:'.hash('sha256',$this->settings['api_key']),(int)$this->settings['budget_24h']);}
    protected function request(array $payload): array {
        $ch=curl_init('https://api.brevo.com/v3/smtp/email');
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>10,CURLOPT_TIMEOUT=>20,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_HTTPHEADER=>['api-key: '.$this->settings['api_key'],'Content-Type: application/json','Accept: application/json'],CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR)]);
        $body=curl_exec($ch);$error=curl_errno($ch);$status=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
        return [$status,is_string($body)?json_decode($body,true):null,$error];
    }
    public function send(string $recipient,array $message): array {
        if(!$this->ready())return ['status'=>'failed','code'=>'brevo_not_configured'];
        $c=$this->settings;$headers=[];
        foreach($message['headers'] ?? [] as $key=>$value){
            if(!in_array($key,['List-Unsubscribe','List-Unsubscribe-Post'],true))continue;
            if($key==='List-Unsubscribe-Post'&&!($c['one_click_dkim_verified'] ?? false))continue;
            if(preg_match('/[\r\n]/',$value))return ['status'=>'failed','code'=>'invalid_header'];
            $headers[$key]=$value;
        }
        $payload=['sender'=>['name'=>$c['from_name'],'email'=>$c['from_email']],
            'to'=>[['email'=>r_email($recipient),'contactPixelTrackingConsent'=>false]],
            'replyTo'=>['email'=>$c['reply_to']],'subject'=>$message['subject'],
            'htmlContent'=>$message['html'],'textContent'=>$message['text']];
        if($headers)$payload['headers']=$headers;
        try{[$status,$body,$error]=$this->request($payload);}catch(Throwable){return ['status'=>'unknown','code'=>'brevo_transport_uncertain'];}
        if($error!==0)return ['status'=>'unknown','code'=>'brevo_transport_uncertain'];
        if($status>=200&&$status<300&&is_array($body)&&is_string($body['messageId'] ?? null))return ['status'=>'accepted','id'=>$body['messageId'],'code'=>'brevo_accepted'];
        if($status===429)return ['status'=>'retry','code'=>'brevo_rate_rejected'];
        if($status>=400&&$status<500)return ['status'=>'failed','code'=>'brevo_rejected_'.$status];
        return ['status'=>'unknown','code'=>'brevo_response_uncertain'];
    }
    /** Não há assinatura de webhook presumida. Conferir eventos no painel do serviço. */
    public function webhook(string $body,array $headers): ?array {return null;}
}
