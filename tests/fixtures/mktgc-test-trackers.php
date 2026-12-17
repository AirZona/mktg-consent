<?php /* Test site only: prints every kind of tracker a client site might have. */
add_action('wp_head',function(){ ?>
<link rel="preconnect" href="https://www.googletagmanager.com"><link rel="dns-prefetch" href="//cdn.callrail.com">
<!-- Google Tag Manager -->
<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer','GTM-TEST123');</script>
<script async src="https://www.googletagmanager.com/gtag/js?id=G-TEST12345"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','G-TEST12345');window.__order=(window.__order||'')+'ga é ✓;';</script>
<script type="text/javascript">(function(c,l,a,r,i,t,y){c[a]=c[a]||function(){(c[a].q=c[a].q||[]).push(arguments)};t=l.createElement(r);t.async=1;t.src="https://www.clarity.ms/tag/"+i;y=l.getElementsByTagName(r)[0];y.parentNode.insertBefore(t,y);})(window,document,"clarity","script","testtest");</script>
<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','1');fbq('track','PageView');</script>
<noscript><img height="1" width="1" src="https://www.facebook.com/tr?id=1&ev=PageView&noscript=1"/></noscript>
<script type="application/ld+json">{"@type":"LocalBusiness","sameAs":"https://www.youtube.com/embed/x"}</script>
<script>window.__siteScript=1;</script>
<?php },1);
add_action('wp_body_open',function(){ echo '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=GTM-TEST123"></iframe></noscript>'; });
add_action('wp_footer',function(){ ?>
<div style="max-width:640px;height:360px;position:relative"><iframe style="width:100%;height:100%" src="https://www.youtube.com/embed/abc123" title="Video"></iframe></div>
<footer class="site-footer"><ul><li><a href="/privacy-policy/" id="pp"><span>Privacy Policy</span></a></li><li><a href="tel:5205550100">520-555-0100</a></li></ul></footer>
<script src="//cdn.callrail.com/companies/1/swap.js?ver=1" id="swapjs-js"></script>
<script src="https://unknown-widget.example.net/w.js"></script>
<?php },5);
/* The site's own address isn't reachable from inside the container; send scanner requests to the web server directly. */
add_filter('pre_http_request',function($r,$a,$u){ if(strpos($u,'http://localhost:8099')!==0){return $r;} $a['headers']['Host']='localhost:8099'; $a['redirection']=0; return wp_remote_get(str_replace('http://localhost:8099','http://wp',$u),$a); },10,3);
