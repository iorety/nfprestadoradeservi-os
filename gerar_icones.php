<?php
/**
 * Gera os ícones PNG para o PWA do Sistema Nova Fase
 * Execute uma vez: http://localhost/sistema_chamados/gerar_icones.php
 */

$iconsDir = __DIR__ . '/icons';
if (!is_dir($iconsDir)) {
    mkdir($iconsDir, 0755, true);
}

$sizes = [72, 96, 128, 144, 152, 192, 384, 512];

foreach ($sizes as $size) {
    $img = imagecreatetruecolor($size, $size);
    
    // Enable alpha
    imagesavealpha($img, true);
    imagealphablending($img, false);
    
    // Background - dark indigo gradient effect
    $bg = imagecolorallocate($img, 99, 102, 241); // #6366f1
    imagefill($img, 0, 0, $bg);
    
    // Add a subtle darker circle border
    $darker = imagecolorallocate($img, 79, 82, 211);
    $borderWidth = max(2, intval($size * 0.03));
    for ($i = 0; $i < $borderWidth; $i++) {
        imagerectangle($img, $i, $i, $size - 1 - $i, $size - 1 - $i, $darker);
    }
    
    // Draw rounded rectangle effect (fill corners with gradient)
    $radius = intval($size * 0.18);
    $cornerColor = imagecolorallocate($img, 99, 102, 241);
    
    // White text "NF" (Nova Fase)
    $white = imagecolorallocate($img, 255, 255, 255);
    
    // Calculate font size
    $fontSize = intval($size * 0.38);
    $text = "NF";
    
    // Try to use built-in font for smaller sizes, GD for all
    // Use imagestring for simplicity (built-in fonts)
    $builtinFontSize = 5; // largest built-in font
    $fontWidth = imagefontwidth($builtinFontSize);
    $fontHeight = imagefontheight($builtinFontSize);
    
    // For proper scaling, draw text with TTF if available, otherwise built-in
    $ttfFont = null;
    $fontPaths = [
        'C:/Windows/Fonts/arialbd.ttf',
        'C:/Windows/Fonts/arial.ttf',
        'C:/Windows/Fonts/segoeui.ttf',
        '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
    ];
    foreach ($fontPaths as $fp) {
        if (file_exists($fp)) {
            $ttfFont = $fp;
            break;
        }
    }
    
    if ($ttfFont && function_exists('imagettftext')) {
        $ttfSize = $size * 0.32;
        $bbox = imagettfbbox($ttfSize, 0, $ttfFont, $text);
        $textW = abs($bbox[2] - $bbox[0]);
        $textH = abs($bbox[7] - $bbox[1]);
        $x = ($size - $textW) / 2 - $bbox[0];
        $y = ($size + $textH) / 2 - $bbox[7] - ($textH * 0.1);
        imagettftext($img, $ttfSize, 0, intval($x), intval($y), $white, $ttfFont, $text);
        
        // Small lightning bolt below
        $boltSize = $ttfSize * 0.35;
        $boltBbox = imagettfbbox($boltSize, 0, $ttfFont, "⚡");
        $boltW = abs($boltBbox[2] - $boltBbox[0]);
        $boltX = ($size - $boltW) / 2 - $boltBbox[0];
        $boltY = $y + $textH * 0.45;
        
        $yellow = imagecolorallocate($img, 250, 204, 21); // yellow
        imagettftext($img, $boltSize, 0, intval($boltX), intval($boltY), $yellow, $ttfFont, "⚡");
    } else {
        // Fallback: use built-in font, scaled by repeating pixels
        $scale = max(1, intval($size / 48));
        $textLen = strlen($text);
        $totalW = $textLen * $fontWidth * $scale;
        $totalH = $fontHeight * $scale;
        $startX = intval(($size - $totalW) / 2);
        $startY = intval(($size - $totalH) / 2);
        
        // Create small image with text
        $small = imagecreatetruecolor($textLen * $fontWidth, $fontHeight);
        $smallBg = imagecolorallocate($small, 99, 102, 241);
        imagefill($small, 0, 0, $smallBg);
        $smallWhite = imagecolorallocate($small, 255, 255, 255);
        imagestring($small, $builtinFontSize, 0, 0, $text, $smallWhite);
        
        // Scale up
        imagecopyresized($img, $small, $startX, $startY, 0, 0, $totalW, $totalH, $textLen * $fontWidth, $fontHeight);
        imagedestroy($small);
    }
    
    $filePath = $iconsDir . '/icon-' . $size . '.png';
    imagepng($img, $filePath);
    imagedestroy($img);
    
    echo "Gerado: icon-{$size}.png<br>";
}

echo "<br><strong>Todos os ícones foram gerados na pasta /icons/</strong>";
echo "<br><br><a href='login_local.php'>← Voltar ao sistema</a>";
?>
