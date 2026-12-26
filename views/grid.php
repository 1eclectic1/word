<?php
/**
 * grid.php - Standalone 6×5 letter grid component
 */
?>
<div class="grid-container">
    <?php for ($r = 0; $r < MAX_TURNS; $r++): ?>
        <?php
        $isEditable = false;
        if (!isset($_SESSION['history'][$r])
            && $r === $currentRowIndex
            && empty($successMsg)
            && empty($errorMsg)
            && empty($_SESSION['solve_solved'])) {
            $isEditable = true;
        }
        ?>
        <div class="word-row<?= $isEditable ? ' active-row' : '' ?>">
<?php for ($c = 0; $c < WORD_LENGTH; $c++): 
$letter = '';
$classState = '';
$colorVal = 'gray';

if (isset($_SESSION['history'][$r])) {
   $letter = $_SESSION['history'][$r]['word'][$c] ?? '';
   $colorVal = $_SESSION['history'][$r]['colors'][$c] ?? 'gray';
   $classState = 'state-' . $colorVal;
} elseif ($isEditable) {
   if ($mode === 'solve') {
      $classState = 'state-gray';
   }
}
?>
                <input type="text" 
                       name="grid_words[<?= $r ?>][<?= $c ?>]" 
                       class="letter-box <?= $classState ?>" 
                       maxlength="1" 
                       value="<?= strtoupper($letter) ?>" 
                       autocomplete="off" 
                       inputmode="none" 
                       readonly
                       data-row="<?= $r ?>" 
                       data-col="<?= $c ?>" 
                       <?= ($mode === 'solve' && $isEditable) ? 'data-clickable="true"' : '' ?>>

                <input type="hidden" 
                       name="grid_colors[<?= $r ?>][<?= $c ?>]" 
                       id="color-<?= $r ?>-<?= $c ?>" 
                       value="<?= $colorVal ?>">
            <?php endfor; ?>
        </div>
    <?php endfor; ?>
</div>
