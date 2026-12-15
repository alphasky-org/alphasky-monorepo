<?php
namespace Alphasky\Theme\Studio;

/** URL references yield design signals only. No scripts, text, cookies or redirects. */
final class ReferencePalette
{
    public function inspect(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        abort_unless(filter_var($url,FILTER_VALIDATE_URL) && ($parts['scheme'] ?? '')==='https'
            && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/D',$host)
            && !array_intersect(['user','pass','port','fragment'],array_keys($parts))
            && !str_contains($url,'\\') && !preg_match('/[\x00-\x20]/',$url),422);
        $ip = gethostbyname($host);
        abort_unless(filter_var($ip,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_GLOBAL_RANGE)
            && $ip !== request()->server('SERVER_ADDR'),422);
        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl,[
            CURLOPT_RESOLVE=>["$host:443:$ip"], CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_PROXY=>'',
            CURLOPT_FOLLOWLOCATION=>false, CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>7,
            CURLOPT_USERAGENT=>'AlphaSky Studio reference reader', CURLOPT_ENCODING=>'',
            CURLOPT_WRITEFUNCTION=>static function ($ch,$chunk) use (&$body) {
                if (strlen($body)+strlen($chunk)>2097152) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        abort_unless($ok && curl_getinfo($curl,CURLINFO_RESPONSE_CODE)===200
            && str_starts_with(strtolower((string)curl_getinfo($curl,CURLINFO_CONTENT_TYPE)), 'text/html'),422);
        return $this->signals($body);
    }

    public function signals(string $html): array
    {
        $html = preg_replace('~<script\b[^>]*>.*?</script>~is','',$html);
        preg_match_all('/#([0-9a-f]{6}|[0-9a-f]{3})\b/i',$html,$matches);
        $counts = array_count_values(array_map('strtolower',$matches[1]));
        arsort($counts);
        $colors = [];
        foreach (array_keys($counts) as $v) {
            $v = (string)$v;
            $color = strlen($v)===3 ? preg_replace('/(.)/','$1$1',$v) : $v;
            if (preg_match('/^[a-f0-9]{6}$/D',$color)) $colors[]='#'.$color;
            if (count($colors)===12) break;
        }
        abort_unless($colors,422);
        return ['colors'=>$colors,'dense'=>substr_count(strtolower($html),'<article')>=5,
            'rounded'=>preg_match('/border-radius:\s*[1-9]/i',$html)===1];
    }
}
