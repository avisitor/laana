<?php
require_once __DIR__ . '/lib/provider.php';
require_once __DIR__ . '/lib/web_error.php';
require_once __DIR__ . '/lib/utils.php';

try {
    $provider = getProvider();
} catch (\Throwable $e) {
    noiiolelo_render_error('page', $e);  // exits with a clear 503/500 error page
}
$sourceID = $_GET['id'] ?: '';
$type = isset($_GET['simplified']) ? 'text' : 'html';
$text = '';
$preWrap = false;

if( $sourceID ) {
    $doc = $provider->getDocument( $sourceID, $type );
    $provider->debuglog( "rawpage doc for $sourceID: " . var_export( $doc, true ) );
    $content = $doc['content'] ?? $doc['text'] ?? '';
    if( $content ) {
        if( $type == 'text' ) {
            $text = str_replace( "\n", "<br />\n", $content );
        } else {
            // Static plain-text sources have LF line breaks but no markup;
            // preserve their formatting instead of letting HTML collapse it.
            $plainText = !preg_match( '/<[a-zA-Z\/?!][^>]*>/', $content );
            $preWrap = $plainText;
            $text = ( $plainText ? htmlspecialchars( $content ) : $content ) . "\n";
        }
    }
}
if( !$text ) {
    $text = "<p>No content found</p>";
}
?>

<!DOCTYPE html>
<html lang="en" class="">
    <head>

<?php include 'common-head.html'; ?>

        <title><?=$sourceID?> <?=$type?> - Noiʻiʻōlelo</title>
        <style>
            body {
            padding: .2em;
            }
     #logo-section-IE-only {
         display: none;
     }
     #logo-section img {
         width: 300px;
     }
     h1 {
         font-size: 1.5em;
     }
        </style>
        <script>
            $(document).ready(function() {
                setTimeout( function() {console.log( "reveal" );reveal();}, 1 );
                $('img').css( 'max-width', '100%' );
            });
        </script>
    </head>
    <body>
      <div class="rawtext"<?= $preWrap ? ' style="white-space: pre-wrap;"' : '' ?>>
      <?=$text?>
      </div>
    </body>
</html>
