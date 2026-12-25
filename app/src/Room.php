<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Spoločný vzhľad herného stola pre živú hru a prehrávanie. */
final class Room
{
    public static function stage(): void
    {
        ?>
  <main class="stage" id="stage">
    <?php self::dealer() ?>
    <div class="rail"><div class="felt"></div></div>
    <div class="deck" id="deck" aria-hidden="true"><span class="card-p back"></span><span class="card-p back"></span><span class="card-p back"></span></div>
    <div class="center">
      <div class="pots" id="pots"></div>
      <div class="board" id="board" aria-label="Spoločné karty"></div>
      <div class="message" id="message" aria-live="polite"></div>
      <ol class="podium" id="podium"></ol>
    </div>
    <div id="bets"></div>
    <div id="seats"></div>
    <div id="fx" aria-hidden="true"></div>
  </main>
        <?php
    }

    private static function dealer(): void
    {
        ?>
    <svg class="dealer-man" id="dealer" viewBox="0 0 160 130" role="img" aria-label="Díler">
      <g class="d-body">
        <path fill="#1f1a22" d="M28 130c0-34 18-50 52-50s52 16 52 50z"/>
        <path fill="#fffdf6" d="M64 82h32l-6 48H70z"/>
        <path fill="#7d2436" d="M58 83l14 47H40c0-24 5-40 18-47zM102 83l-14 47h32c0-24-5-40-18-47z"/>
        <circle cx="80" cy="112" r="1.800" fill="#1f1a22"/><circle cx="80" cy="122" r="1.800" fill="#1f1a22"/>
        <path fill="#f4b731" d="M80 92l-13-7v14zM80 92l13-7v14z"/><circle cx="80" cy="92" r="3.200" fill="#d99a18"/>
      </g>
      <g class="d-head">
        <path fill="#d9a07c" d="M70 66h20v14c0 6-20 6-20 0z"/>
        <circle cx="54" cy="50" r="5.500" fill="#e3ad89"/><circle cx="106" cy="50" r="5.500" fill="#e3ad89"/>
        <path fill="#eebb98" d="M56 40c0-18 10-26 24-26s24 8 24 26c0 20-9 34-24 34S56 60 56 40z"/>
        <path fill="#3a2420" d="M54 44C50 22 62 8 82 8c18 0 28 12 24 36-3-3-4-9-5-14-10 1-24-1-33-7-4 6-8 13-14 21z"/>
        <g class="d-eyes" fill="#2b1a18"><circle cx="70" cy="46" r="2.800"/><circle cx="90" cy="46" r="2.800"/></g>
        <path d="M65 39c3-2 7-2 9 0M86 39c3-2 7-2 9 0" stroke="#3a2420" stroke-width="2.200" fill="none" stroke-linecap="round"/>
        <path fill="#3a2420" d="M80 56c-3-3-9-2-13 2 5 2 10 2 13 0 3 2 8 2 13 0-4-4-10-5-13-2z"/>
        <path d="M73 63c4 3 10 3 14 0" stroke="#8c4a3a" stroke-width="2" fill="none" stroke-linecap="round"/>
      </g>
      <g class="d-arm d-left"><path d="M34 100c-8 10-6 20 14 24" stroke="#fffdf6" stroke-width="15" fill="none" stroke-linecap="round"/><circle cx="52" cy="124" r="7.500" fill="#eebb98"/></g>
      <g class="d-arm d-right"><path d="M126 100c8 10 6 20-14 24" stroke="#fffdf6" stroke-width="15" fill="none" stroke-linecap="round"/><circle cx="108" cy="124" r="7.500" fill="#eebb98"/></g>
    </svg>
        <?php
    }
}
