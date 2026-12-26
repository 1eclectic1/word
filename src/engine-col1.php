<?php
// src/engine-col1.php
declare(strict_types=1);

/**
 * Returns a compact pattern key (0-242) for guess vs secret.
 * 0 = gray, 1 = yellow, 2 = green for each of the 5 positions.
 */
function engine_pattern_key(string $guess, string $secret): int {
    $g = str_split($guess);
    $s = str_split($secret);
    $result = array_fill(0, 5, 0);          // 0 gray
    $secretCounts = array_count_values($s);

    // Greens first
    for ($i = 0; $i < 5; $i++) {
        if ($g[$i] === $s[$i]) {
            $result[$i] = 2;
            $secretCounts[$g[$i]]--;
        }
    }
    // Yellows
    for ($i = 0; $i < 5; $i++) {
        if ($result[$i] === 2) continue;
        if (isset($secretCounts[$g[$i]]) && $secretCounts[$g[$i]] > 0) {
            $result[$i] = 1;
            $secretCounts[$g[$i]]--;
        }
    }

    // Pack into a single integer 0-242
    $key = 0;
    for ($i = 0; $i < 5; $i++) {
        $key = $key * 3 + $result[$i];
    }
    return $key;
}

/**
 * Shannon entropy of the partition produced by $probe against $answers.
 * Higher = better information gain.
 */
function engine_entropy(string $probe, array $answers): float {
    $buckets = [];
    $n = count($answers);
    if ($n === 0) return 0.0;

    foreach ($answers as $ans) {
        $key = engine_pattern_key($probe, $ans);
        $buckets[$key] = ($buckets[$key] ?? 0) + 1;
    }

    $entropy = 0.0;
    foreach ($buckets as $count) {
        $p = $count / $n;
        $entropy -= $p * log($p, 2);
    }
    return $entropy;
}

/**
 * Builds the strategic information-hunting probe suggestions.
 */
function engine_build_column1(
    array $dictionary,
    array $col2List,                 // remaining possible answers (keyed by word)
    array $globalPercentages,
    string $greenPattern,
    array $yellowSlots,
    string $grayString,
    int $turnsRemaining
): array {

    // ----------------------------------------------------------
    // 1. OPENING BOOK – blank board only
    // ----------------------------------------------------------
    $isBlankBoard = ($greenPattern === '.....'
        && $grayString === ''
        && implode('', $yellowSlots) === '');

    if ($isBlankBoard) {
        $starters = [
            'slate', 'crane', 'trace', 'crate', 'slant',
            'soare', 'roate', 'raise', 'arise', 'stare',
            'irate', 'adieu', 'audio', 'tears', 'least',
            'steal', 'stone', 'store', 'snare', 'carte'
        ];
        $scored = [];
        foreach ($starters as $i => $w) {
            if (in_array($w, $dictionary, true)) {
                $scored[$w] = 100.0 - $i;
            }
        }
        arsort($scored);
        return $scored;
    }

    // ----------------------------------------------------------
    // 2. Prepare data
    // ----------------------------------------------------------
    $answers = array_keys($col2List);          // list of remaining answers
    $nAnswers = count($answers);
    $earlyGame = ($turnsRemaining >= 4);

    // Known letters (green + yellow + gray) – used for the fallback heuristic
    $knownLetters = [];
    for ($i = 0; $i < 5; $i++) {
        if ($greenPattern[$i] !== '.') {
            $knownLetters[$greenPattern[$i]] = true;
        }
    }
    foreach ($yellowSlots as $slot) {
        foreach (str_split($slot) as $ch) {
            if ($ch !== '' && $ch !== '.') $knownLetters[$ch] = true;
        }
    }
    foreach (str_split($grayString) as $ch) {
        if ($ch !== '') $knownLetters[$ch] = true;
    }

    // Letters that still appear in possible answers and are not yet known
    $stillPossible = [];
    foreach ($answers as $ans) {
        foreach (str_split($ans) as $ch) {
            if (!isset($knownLetters[$ch])) {
                $stillPossible[$ch] = true;
            }
        }
    }

    // ----------------------------------------------------------
    // 3. Candidate filtering (never suggest a word that re-uses a pure gray)
    // ----------------------------------------------------------
    $candidates = [];
    foreach ($dictionary as $word) {
        $skip = false;
        for ($i = 0; $i < 5; $i++) {
            if (str_contains($grayString, $word[$i])) {
                $skip = true;
                break;
            }
        }
        if (!$skip) {
            $candidates[] = $word;
        }
    }

    $scored = [];

    // ----------------------------------------------------------
    // 4. Main scoring
    // ----------------------------------------------------------
    // When the remaining answer set is small enough, pure entropy is both
    // accurate and fast enough for a web request.
    $useEntropy = ($nAnswers > 0 && $nAnswers <= 140);

    if ($useEntropy) {
        // Rank every legal probe by expected information
        foreach ($candidates as $word) {
            $H = engine_entropy($word, $answers);

            // Small secondary bonuses so that, among equal-entropy words,
            // we still prefer probes that introduce new letters and avoid
            // pure answers early.
            $unique = array_unique(str_split($word));
            $newUseful = 0;
            foreach ($unique as $ch) {
                if (isset($stillPossible[$ch])) $newUseful++;
            }

            $bonus = 0.0;
            if (!array_key_exists($word, $col2List)) {
                $bonus += 0.15;                     // prefer true probes
            }
            $bonus += $newUseful * 0.04;
            if (count($unique) === 5) $bonus += 0.08;

            $scored[$word] = $H + $bonus;
        }
    } else {
        // Fallback: improved letter-coverage heuristic (original + frequency weight)
        foreach ($candidates as $word) {
            $unique = array_unique(str_split($word));
            $score  = 0.0;

            // weak positional frequency
            for ($i = 0; $i < 5; $i++) {
                $score += ($globalPercentages[$word[$i]][$i] ?? 0.0) * 0.25;
            }

            if (!array_key_exists($word, $col2List)) {
                $score += 18.0;
            }

            $newUseful = 0;
            foreach ($unique as $ch) {
                if (isset($stillPossible[$ch])) {
                    $newUseful++;
                    // weight by how common the letter still is among remaining answers
                    $freq = 0;
                    foreach ($answers as $a) {
                        if (str_contains($a, $ch)) $freq++;
                    }
                    $score += 12.0 + ($freq / max(1, $nAnswers)) * 15.0;
                } else {
                    $score -= 6.0;
                }
            }
            if ($newUseful >= 4) $score += 20.0;
            if (count($unique) === 5) $score += 10.0;

            // discourage ending in Y when Y is not needed
            if ($word[4] === 'y' && !isset($stillPossible['y'])) {
                $score -= 25.0;
            }

            $scored[$word] = $score;
        }
    }

    arsort($scored);
    return $scored;
}
