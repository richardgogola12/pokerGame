-- Odtlačok adresy a názov prehliadača hra na nič nepotrebuje, preto sa už neukladajú a staré sa zahodia.
UPDATE poker_game_sessions SET ip_hash='', user_agent='';
UPDATE poker_game_audit SET ip_hash='';
-- Do mena pri prihlásení sa dá omylom napísať heslo. V denníku ostanú iba mená účtov, ktoré existujú.
UPDATE poker_game_audit a LEFT JOIN poker_game_users u ON u.username = a.detail SET a.detail='' WHERE a.event='login_fail' AND u.id IS NULL;
