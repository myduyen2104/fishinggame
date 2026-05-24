<?php

$outputDir = __DIR__ . '/../public/images/cards-svg';
$templateFile = $outputDir . '/card-template.svg';

if (!is_file($templateFile)) {
    fwrite(STDERR, "Missing template: {$templateFile}\n");
    exit(1);
}

$template = file_get_contents($templateFile);

$suits = [
    'H' => ['id' => 'heart', 'name' => 'hearts', 'color' => '#e00000'],
    'D' => ['id' => 'diamond', 'name' => 'diamonds', 'color' => '#e00000'],
    'C' => ['id' => 'club', 'name' => 'clubs', 'color' => '#111111'],
    'S' => ['id' => 'spade', 'name' => 'spades', 'color' => '#111111'],
];

$ranks = [
    'A' => 'ace',
    '2' => '2',
    '3' => '3',
    '4' => '4',
    '5' => '5',
    '6' => '6',
    '7' => '7',
    '8' => '8',
    '9' => '9',
    '10' => '10',
    'J' => 'jack',
    'Q' => 'queen',
    'K' => 'king',
];

function buildCardSvg(string $template, string $rank, array $suit): string
{
    $svg = $template;
    $rankFontSize = $rank === '10' ? 58 : 68;

    $svg = preg_replace('/--suit-color:\s*#[0-9a-fA-F]{6};/', '--suit-color: ' . $suit['color'] . ';', $svg);
    $svg = preg_replace('/--text-color:\s*#[0-9a-fA-F]{6};/', '--text-color: ' . $suit['color'] . ';', $svg);
    $svg = preg_replace('/font-size:\s*\d+px;/', 'font-size: ' . $rankFontSize . 'px;', $svg);
    $rankX = $rank === '10' ? '44' : '42';
    $svg = preg_replace_callback(
        '/<text class="card-value" x="\d+" y="20">A<\/text>/',
        fn() => '<text class="card-value" x="' . $rankX . '" y="20">' . $rank . '</text>',
        $svg
    );
    $svg = str_replace('href="#heart"', 'href="#' . $suit['id'] . '"', $svg);
    $svg = str_replace('fill="var(--card-bg)"', 'fill="#ffffff"', $svg);
    $svg = str_replace('fill: var(--text-color);', 'fill: ' . $suit['color'] . ';', $svg);
    $svg = str_replace('fill: var(--suit-color);', 'fill: ' . $suit['color'] . ';', $svg);

    return $svg;
}

$count = 0;
foreach ($suits as $suit) {
    foreach ($ranks as $rank => $fileRank) {
        $file = sprintf('%s/%s_of_%s.svg', $outputDir, $fileRank, $suit['name']);
        file_put_contents($file, buildCardSvg($template, $rank, $suit));
        $count++;
    }
}

echo "Generated {$count} SVG cards in {$outputDir}\n";
