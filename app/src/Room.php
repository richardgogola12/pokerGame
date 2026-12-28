<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Spoločný vzhľad herného stola pre živú hru a prehrávanie. */
final class Room
{
    public static function stage(string $game = 'poker'): void
    {
        ?>
  <main class="stage" id="stage">
    <div class="scene" aria-hidden="true"></div>
    <?php $croupier = in_array($game, ['poker', 'faraon', 'blackjack'], true); // inde rozdávajú hráči alebo sa karty nerozdávajú
    $croupier && self::dealer('d-behind', 'telo', 'diler', 1248, 668) ?>
    <div class="rail"><div class="felt"></div></div>
    <?php $croupier && self::dealer('d-front', 'ruky', 'diler-ruky', 1800, 1152) ?>
    <?php if ($game === 'poker' || $game === 'blackjack'): ?><div class="deck" id="deck" aria-hidden="true"><span class="card-p back"></span><span class="card-p back"></span><span class="card-p back"></span></div><?php endif ?>
    <div class="center">
      <div class="jackpot-line" id="jackpot" hidden></div>
      <div class="pots" id="pots"></div>
      <?php if ($game === 'faraon'): ?>
      <div class="faraon" id="faraon" hidden>
        <button class="deck" id="deck" type="button" aria-label="Balíček, potiahnuť si"><span class="card-p back"></span><span class="card-p back"></span><span class="card-p back"></span><b id="deck-count"></b></button>
        <div class="pile" id="pile" aria-label="Kôpka"></div>
        <div class="suit-badge" id="suit" hidden></div>
      </div>
      <?php elseif ($game === 'blackjack'): ?>
      <div class="bank-row"><div class="bank" id="bank" aria-label="Karty krupiéra"></div><b class="bj-sum" id="bank-sum" hidden></b></div>
      <?php elseif ($game === 'obesenec'): ?>
      <div class="cat" id="cat"></div>
      <div class="word" id="word" role="img"></div>
      <?php elseif ($game === 'kreslenie'): ?>
      <div class="easel"><canvas id="canvas" width="900" height="900" role="img" aria-label="Kresba"></canvas></div>
      <div class="word" id="word" role="img"></div>
      <?php elseif ($game === 'clovece'): ?>
      <div class="ludo" id="ludo" aria-label="Hracia plocha"></div>
      <?php elseif ($game === 'futbal'): ?>
      <div class="chain" id="chain" aria-hidden="true"></div>
      <div class="ball-word" id="word" aria-live="polite"></div>
      <div class="burn" id="burn" role="timer" aria-label="Koľko sekúnd ešte bude bomba tikať" hidden><b></b><span></span></div>
      <?php elseif ($game === 'mesto'): ?>
      <div class="letter" id="letter"></div>
      <div class="sheet" id="sheet" tabindex="0" aria-label="Odpovede"></div>
      <?php elseif ($game === 'spion'): ?>
      <div class="dossier" id="dossier"></div>
      <div class="feed" id="feed" aria-live="polite" tabindex="0" aria-label="Otázky a odpovede"></div>
      <?php elseif ($game === 'zolik'): ?>
      <div class="piles">
        <button class="zstock" id="deck" type="button" aria-label="Balíček, potiahnuť si"><span class="card-p back"></span><span class="card-p back"></span><b id="deck-count"></b></button>
        <button class="zpile" id="pile" type="button" aria-label="Odhodené karty"></button>
      </div>
      <div class="melds" id="melds"></div>
      <div class="zhand" id="hand"></div>
      <?php elseif (in_array($game, Tables::PARTY, true)): ?>
      <div class="party" id="party"></div>
      <?php elseif ($game === 'sedma'): ?>
      <div class="cross" id="cross" aria-label="Štich"></div>
      <?php endif ?>
      <div class="board" id="board" aria-label="Spoločné karty"></div>
      <div class="board second" id="board2" aria-label="Druhé dohranie" hidden></div>
      <div class="message" id="message" aria-live="polite"></div>
      <ol class="podium" id="podium"></ol>
    </div>
    <?php if ($game === 'sedma'): ?>
    <div class="stock" id="deck" aria-label="Balíček"><span class="card-p back"></span><span class="card-p back"></span><b id="deck-count"></b></div>
    <div class="pair ours" id="pair-0" hidden></div>
    <div class="pair" id="pair-1" hidden></div>
    <?php endif ?>
    <?php if ($game === 'blackjack'): ?><div class="hearts" id="hearts" role="img"></div><?php endif ?>
    <div id="bets"></div>
    <div id="seats"></div>
    <div class="barman" id="barman" hidden></div>
    <div class="croupier" id="croupier" role="status" hidden></div>
    <div id="fx" aria-hidden="true"></div>
  </main>
        <?php
    }

    /** Telo stojí za stolom a ruky ležia na mantineli, preto sú to dve vrstvy. V každej je pás snímok, ktorý posúva diler.js. */
    private static function dealer(string $class, string $part, string $file, int $width, int $height): void
    {
        echo '<div class="dealer-man ' . $class . '" aria-hidden="true"><img class="d-' . $part . '" src="' . Page::asset("img/stol/$file.png")
            . '" width="' . $width . '" height="' . $height . '" alt="" draggable="false"></div>';
    }
}
