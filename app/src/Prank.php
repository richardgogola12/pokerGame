<?php
declare(strict_types=1);
defined('POKER') or exit;

/** Nastavenie žartov, samotný priebeh je v Pranks. */
final class Prank
{
    public const WEAR = ['nos' => 'klaunský nos', 'usi' => 'somárske uši', 'kral' => 'Kráľ smoly', 'cumlik' => 'cumlík'];
    public const DIRT = ['🍅', '🥚', '🥧'];
    public const PICK = 30;          // sekúnd na výber trestu
    public const DRUNK = 3;          // prehier za sebou, kým sa hráčovi zakrúti hlava
    public const HEN_EVERY = 300;    // sekúnd, najmenej toľko medzi dvoma sliepkami
    public const HEN_CHANCE = 6;     // raz za toľko rozdaní
    public const HEN_RUN = 9000;     // ms, ako dlho beží cez stôl
}
