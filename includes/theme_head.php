<?php /* Sets the theme before the stylesheet loads, so pages never flash the wrong colours. Saved choice first, then the device setting. */ ?>
<meta name="color-scheme" content="light dark">
<script>(function(){var t=null;try{t=localStorage.getItem('wp-theme');}catch(e){}if(t!=='dark'&&t!=='light'){t=window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light';}document.documentElement.setAttribute('data-theme',t);})();</script>
