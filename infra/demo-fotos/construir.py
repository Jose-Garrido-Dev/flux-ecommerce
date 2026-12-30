#!/usr/bin/env python3
"""
Descarga y prepara las fotografías del catálogo de demostración (flux:demo).

Origen: Amazon Berkeley Objects (CC BY 4.0), ver backend/database/demo/LICENCIA-IMAGENES.md.
Lee backend/database/demo/catalogo.json y escribe backend/database/demo/images/*.webp.
Solo hace falta para cambiar las fotos: las ya preparadas vienen en el repositorio.

Uso: pip install pillow && python3 infra/demo-fotos/construir.py [carpeta de caché]
"""
import csv, glob, gzip, json, os, re, sys, unicodedata, urllib.request
from concurrent.futures import ThreadPoolExecutor
from PIL import Image, ImageChops

RAIZ = os.path.abspath(os.path.join(os.path.dirname(__file__), "../.."))
DEMO = os.path.join(RAIZ, "backend/database/demo")
CACHE = sys.argv[1] if len(sys.argv) > 1 else "/tmp/abo"
URL = "https://amazon-berkeley-objects.s3.amazonaws.com/"
FONDO = (241, 241, 239)  # fondo de estudio común a todos los productos recortados


def baja(ruta, destino):
    if not os.path.exists(destino):
        os.makedirs(os.path.dirname(destino), exist_ok=True)
        with urllib.request.urlopen(URL + ruta, timeout=120) as r, open(destino + ".parcial", "wb") as f:
            f.write(r.read())
        os.rename(destino + ".parcial", destino)
    return destino


def slug(t):
    t = unicodedata.normalize("NFD", t.lower()).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", t).strip("-")


catalogo = json.load(open(os.path.join(DEMO, "catalogo.json"), encoding="utf-8"))
trabajos = {}
for c in catalogo["categorias"]:
    trabajos["cat-" + slug(c["nombre"])] = c["foto"]
for nombre, foto in catalogo["extras"].items():
    trabajos[nombre] = foto
for p in catalogo["productos"]:
    for color, fotos in p["colores"].items():
        for n, foto in enumerate(fotos, 1):
            trabajos["-".join(filter(None, ["demo", slug(p["nombre"]), color, str(n)]))] = foto

usados = {f.split(":")[0] for f in trabajos.values()}
imagenes = {r["image_id"]: r["path"] for r in csv.DictReader(gzip.open(baja("images/metadata/images.csv.gz", f"{CACHE}/images.csv.gz"), "rt"))}
articulos = {}
for x in "0123456789abcdef":
    for linea in gzip.open(baja(f"listings/metadata/listings_{x}.json.gz", f"{CACHE}/listings_{x}.json.gz")):
        if linea[13:23].decode() in usados or any(u.encode() in linea for u in usados):
            d = json.loads(linea)
            if d["item_id"] in usados and d["item_id"] not in articulos:
                articulos[d["item_id"]] = [i for i in [d.get("main_image_id"), *d.get("other_image_id", [])] if i in imagenes]


def prepara(par):
    nombre, foto = par
    articulo, n = foto.split(":")
    i = articulos[articulo][int(n)]
    im = Image.open(baja("images/original/" + imagenes[i], f"{CACHE}/o/{i}.jpg")).convert("RGB")
    w, h = im.size
    esquinas = [im.getpixel((x, y)) for x in (3, w - 4) for y in (3, h - 4)]
    caja = ImageChops.difference(im, Image.new("RGB", im.size, "white")).convert("L").point(lambda v: 255 if v > 12 else 0).getbbox()
    blanco = sum(min(p) > 244 for p in esquinas)
    entero = caja and caja[0] > 4 and caja[1] > 4 and caja[2] < w - 4 and caja[3] < h - 4
    if blanco == 4 and entero:
        # Producto recortado sobre blanco: se centra en un lienzo 4:5 con el fondo de estudio
        im = im.crop(caja)
        lienzo = Image.new("RGB", (1200, 1500), "white")
        f = min(1040 / im.width, 1180 / im.height)
        im = im.resize((round(im.width * f), round(im.height * f)), Image.LANCZOS)
        lienzo.paste(im, ((1200 - im.width) // 2, (1500 - im.height) // 2 + (60 if im.height < 800 else 0)))
        im = ImageChops.multiply(lienzo, Image.new("RGB", lienzo.size, FONDO))
    else:
        if blanco >= 2:  # detalle sobre blanco: mismo fondo de estudio
            im = ImageChops.multiply(im, Image.new("RGB", im.size, FONDO))
        im.thumbnail((2000, 2000) if nombre == "portada" else (1200, 1500), Image.LANCZOS)
    im.save(f"{DEMO}/images/{nombre}.webp", quality=70, method=6)


for viejo in glob.glob(f"{DEMO}/images/*"):
    os.remove(viejo)
with ThreadPoolExecutor(8) as ex:
    list(ex.map(prepara, trabajos.items()))
print(len(trabajos), "imágenes")
