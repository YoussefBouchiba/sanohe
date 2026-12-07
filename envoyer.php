<?php
/* Réception du formulaire de contact SANOHE (hébergement Infomaniak, PHP).
   Appelé par assets/js/main.js via data-endpoint="envoyer.php". Répond en JSON. */

const DESTINATAIRE = 'contact@sanohe.fr';   // reçoit les messages
const EXPEDITEUR   = 'contact@sanohe.fr';   // doit être une adresse existante sur le domaine sanohe.fr

const SECRET = '9090891df567603e4cff3638c8aaf381114048dce59f6eac';   // clé secrète du captcha : à garder privée (modifiable)

header('Content-Type: application/json; charset=utf-8');

/* Captcha maison : question de calcul signée (sans service externe, sans cookie) */
function signer(int $ts, int $rep): string {
    return hash_hmac('sha256', $ts . '|' . $rep, SECRET);
}

function reponse(int $code, bool $ok, string $msg = ''): never {
    http_response_code($code);
    echo json_encode(['ok' => $ok, 'message' => $msg], JSON_UNESCAPED_UNICODE);
    exit;
}

/* GET ?captcha : renvoie une nouvelle question et son jeton signé */
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['captcha'])) {
    header('Cache-Control: no-store');
    $a = random_int(2, 9); $b = random_int(2, 9);
    $ts = time();
    echo json_encode(['question' => "Combien font $a + $b ?", 'ts' => $ts, 'sig' => signer($ts, $a + $b)]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reponse(405, false, 'Méthode non autorisée.');

/* Champ piège anti-robot : on fait comme si tout allait bien */
if (!empty($_POST['website'])) reponse(200, true);

/* Nettoyage : une seule ligne pour les champs d'en-tête (évite l'injection d'en-têtes) */
$ligne = fn(string $k): string => trim(preg_replace('/[\r\n\t]+/', ' ', (string)($_POST[$k] ?? '')));

$nom     = $ligne('nom');
$tel     = $ligne('telephone');
$email   = $ligne('email');
$societe = $ligne('societe');
$message = trim((string)($_POST['message'] ?? ''));
$accord  = !empty($_POST['consentement']);

/* Vérification du captcha : bonne réponse, jeton authentique, ni trop rapide (robot) ni périmé */
$ts  = (int)($_POST['captcha_ts'] ?? 0);
$sig = (string)($_POST['captcha_sig'] ?? '');
$rep = (int)trim((string)($_POST['captcha_reponse'] ?? ''));
$age = time() - $ts;
if ($ts === 0 || !hash_equals(signer($ts, $rep), $sig) || $age < 3 || $age > 7200) {
    reponse(422, false, 'Réponse anti-spam incorrecte ou expirée. Réessayez.');
}

if (mb_strlen($nom) < 2 || mb_strlen($nom) > 100
    || !filter_var($email, FILTER_VALIDATE_EMAIL)
    || strlen(preg_replace('/\D/', '', $tel)) < 8
    || mb_strlen($message) < 5 || mb_strlen($message) > 5000
    || !$accord) {
    reponse(422, false, 'Formulaire incomplet ou invalide.');
}

$corps = "Nouvelle demande de contact depuis sanohe.fr\n\n"
       . "Nom : $nom\n"
       . "Téléphone : $tel\n"
       . "E-mail : $email\n"
       . ($societe !== '' ? "Société / Collectivité : $societe\n" : '')
       . "\nMessage :\n$message\n";

$sujet = mb_encode_mimeheader('Demande de contact – ' . $nom, 'UTF-8');
$entetes = [
    'From' => 'SANOHE site web <' . EXPEDITEUR . '>',
    'Reply-To' => $email,
    'MIME-Version' => '1.0',
    'Content-Type' => 'text/plain; charset=UTF-8',
];

$envoye = mail(DESTINATAIRE, $sujet, $corps, $entetes, '-f' . EXPEDITEUR);
if (!$envoye) reponse(500, false, "L'envoi a échoué.");
reponse(200, true, 'Message envoyé.');
