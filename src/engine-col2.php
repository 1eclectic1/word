<?php
// src/engine-col2.php
declare(strict_types=1);

function engine_build_column2(array $dictionary, string $green, array $yellows, string $grays): array {
   $candidates = [];
   foreach ($dictionary as $word) {
      if (engine_fits_constraints($word, $green, $yellows, $grays)) {
         $candidates[] = $word;
      }
   }

   $localPercentages = [];
   engine_compile_percentages($candidates, $localPercentages);

   $scored = [];
   foreach ($candidates as $word) {
      $score = 0.0;
      $seen  = [];

      for ($i = 0; $i < 5; $i++) {
         $ch   = $word[$i];
         $freq = $localPercentages[$ch][$i] ?? 0.0;

         if (isset($seen[$ch])) {
            // Strong penalty / diminishing returns for repeats
            $score += $freq * 0.15;   // try 0.0–0.25; 0.0 is pure “unique only”
         } else {
            $score += $freq;
            $seen[$ch] = true;
         }
      }

      // Optional small uniqueness bonus (mirrors the spirit of col1)
      $uniq = count($seen);
      if ($uniq === 5) {
         $score += 8.0;
      } elseif ($uniq === 4) {
         $score += 3.0;
      }

      $scored[$word] = $score;
   }

   // Sort high to low but keep the internal score values intact
   arsort($scored);
   return $scored; 
}

