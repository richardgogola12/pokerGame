# Díler

Obrázky `assets/img/stol/diler.png` (telo a hlava) a `diler-ruky.png` (ruky) sú pásy snímok z 3D modelu. Prehráva ich `assets/js/diler.js`, poradie snímok je v oboch rovnaké ako v `pack.py`.

Postava, oblečenie, vlasy a textúry sú z projektu MakeHuman, licencia CC0 1.0 (voľné dielo). Balíky s nimi sú v npm balíku `ara3d-data`, jeho priečinok `package/assets` patrí sem ako `data`.

    pip install bpy pillow      # Python 3.13, treba aj program pngquant
    python suit.py              # farby obleku
    python out.py vsetko        # vyrenderuje snímky do priečinka f
    python pack.py              # poskladá pásy diler-q.png a diler-ruky-q.png

Polohy rúk sú vo `frames.py`, kamera a svetlá v `pose.py` a `scene.py`.
