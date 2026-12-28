# Obrázky hier na úvodnej stránke

`assets/img/hry/<hra>.png` sú 3D scény poskladané z jednoduchých tvarov. Scény sú v `hry.py`, tvary, svetlá a kamera v `kniznica.py`.

    pip install bpy fonttools brotli                 # Python 3.13, treba aj pngquant a Playwright
    python pismo.py textury                          # písmo webu pre nápisy
    node textury.js http://localhost:8099/ textury   # karty tak, ako ich kreslí hra
    python hry.py textury vystup [hra…]              # vyrenderuje všetky alebo iba vymenované
    pngquant --quality 60-88 --speed 1 --ext .png --force vystup/*.png

S premennou `NAHLAD=1` sa renderuje rýchly malý náhľad. Nová hra potrebuje funkciu so svojím id v `hry.py` a riadok v `Guide::TILES`.
