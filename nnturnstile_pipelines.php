<?php
/**
 * Cloudflare Turnstile sur le formulaire de forum (commentaires des articles).
 *
 * Clés : NN_TURNSTILE_SITEKEY (publique) et NN_TURNSTILE_SECRET (secrète), lues dans les variables d'environnement
 * puis dans les constantes de config/api.php (fermé au web, hors git). Sans clé : Turnstile inactif, le forum garde
 * la protection de NoSpam. La clé secrète ne quitte jamais le serveur.
 * Documentation consultée le 7 décembre 2026 :
 * https://developers.cloudflare.com/turnstile/get-started/server-side-validation/
 */
if (!defined('_ECRIRE_INC_VERSION')) {
	return;
}

const NNTURNSTILE_FORMULAIRES = ['forum'];

function nnturnstile_cle(string $nom): string {
	$v = getenv($nom);
	if (is_string($v) && $v !== '') {
		return $v;
	}
	return defined($nom) ? (string) constant($nom) : '';
}

function nnturnstile_actif(): bool {
	return nnturnstile_cle('NN_TURNSTILE_SITEKEY') !== '' && nnturnstile_cle('NN_TURNSTILE_SECRET') !== '';
}

/** Widget avant chaque bouton d'envoi du formulaire (saisie et prévisualisation : un jeton par envoi). */
function nnturnstile_formulaire_fond($flux) {
	if (!in_array($flux['args']['form'] ?? '', NNTURNSTILE_FORMULAIRES, true) || !nnturnstile_actif()) {
		return $flux;
	}
	$widget = '<div class="cf-turnstile" data-sitekey="' . attribut_html(nnturnstile_cle('NN_TURNSTILE_SITEKEY'))
		. '" data-action="commentaire" data-language="fr" data-theme="auto"></div>';
	// Rendu explicite : le formulaire SPIP se redessine en ajax (après une erreur, par exemple) et le widget
	// doit alors être affiché de nouveau. Ce script est rejoué à chaque fois ; l'API Cloudflare n'est chargée qu'une fois.
	$script = '<script>(function(){'
		. 'function r(){if(!window.turnstile){return;}'
		. 'document.querySelectorAll(".cf-turnstile:not([data-nn-rendu])").forEach(function(e){e.setAttribute("data-nn-rendu","");window.turnstile.render(e);});}'
		. 'window.nnTurnstileRendre=r;'
		. 'if(window.turnstile){r();}'
		. 'else if(!document.getElementById("nn-turnstile-api")){var s=document.createElement("script");s.id="nn-turnstile-api";'
		. 's.src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=nnTurnstileRendre";s.async=true;document.head.appendChild(s);}'
		. '})();</script>';
	// un widget par <form> : avant ses boutons, sinon juste avant sa fermeture (formulaire de prévisualisation)
	$n = 0;
	$html = preg_replace_callback('#<form\b.*?</form>#s', function ($m) use ($widget, &$n) {
		$n++;
		$f = preg_replace('#<p class="boutons">#', $widget . '$0', $m[0], 1, $fait);
		return $fait ? $f : substr($m[0], 0, -7) . $widget . '</form>';
	}, $flux['data']);
	if ($n) {
		$flux['data'] = $html . $script;
	}
	return $flux;
}

/** Vérification côté serveur : jeton présent, valide, pour ce site et cette action. Sinon, message refusé. */
function nnturnstile_formulaire_verifier($flux) {
	if (!in_array($flux['args']['form'] ?? '', NNTURNSTILE_FORMULAIRES, true) || !nnturnstile_actif()) {
		return $flux;
	}
	$jeton = _request('cf-turnstile-response');
	$erreur = 'Merci de confirmer que vous n’êtes pas un robot, puis de renvoyer votre message.';
	if (!is_string($jeton) || $jeton === '' || strlen($jeton) > 2048) {
		$flux['data']['message_erreur'] = $erreur;
		return $flux;
	}
	$r = nnturnstile_siteverify($jeton);
	$hote = parse_url($GLOBALS['meta']['adresse_site'] ?? '', PHP_URL_HOST);
	$ok = !empty($r['success'])
		&& (($r['action'] ?? 'commentaire') === 'commentaire')
		&& (!$hote || empty($r['hostname']) || strcasecmp($r['hostname'], $hote) === 0 || str_starts_with((string) nnturnstile_cle('NN_TURNSTILE_SECRET'), '1x0000'));
	if (!$ok) {
		spip_log('turnstile refus : ' . implode(',', (array) ($r['error-codes'] ?? ['hote/action'])), 'nnturnstile' . _LOG_INFO);
		$flux['data']['message_erreur'] = $erreur;
	}
	return $flux;
}

function nnturnstile_siteverify(string $jeton): array {
	if (defined('NNTURNSTILE_SIMULATEUR') && is_callable(NNTURNSTILE_SIMULATEUR)) { // tests uniquement
		return call_user_func(NNTURNSTILE_SIMULATEUR, $jeton);
	}
	$ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
	curl_setopt_array($ch, [
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => http_build_query(array_filter([
			'secret' => nnturnstile_cle('NN_TURNSTILE_SECRET'),
			'response' => $jeton,
			'remoteip' => $GLOBALS['ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? ''),
		])),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT => 10,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
	]);
	$res = curl_exec($ch);
	curl_close($ch);
	$j = is_string($res) ? json_decode($res, true) : null;
	return is_array($j) ? $j : ['success' => false, 'error-codes' => ['indisponible']];
}
