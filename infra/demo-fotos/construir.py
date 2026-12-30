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
from PIL import Image, ImageChops, ImageDraw, ImageFilter, ImageMath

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
fondos = {}
for c in catalogo["categorias"]:
    trabajos["rubro-" + slug(c["nombre"])] = c["foto"]
    if "fondo" in c:
        fondos["rubro-" + slug(c["nombre"])] = c["fondo"]
for nombre, foto in catalogo["recortes"].items():
    trabajos[nombre] = foto
    fondos[nombre] = None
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


def recorta(im):
    """Producto sin fondo: solo se borra el blanco que toca el borde, así no se agujerean las partes claras."""
    im = im.crop(ImageChops.difference(im, Image.new("RGB", im.size, "white")).convert("L").point(lambda v: 255 if v > 12 else 0).getbbox())
    im.thumbnail((1400, 1400), Image.LANCZOS)
    marco = Image.new("RGB", (im.width + 8, im.height + 8), "white")
    marco.paste(im, (4, 4))
    relleno = marco.copy()
    ImageDraw.floodfill(relleno, (0, 0), (255, 0, 255), thresh=24)
    rosa = Image.new("RGB", marco.size, (255, 0, 255))
    # Huecos encerrados de blanco puro (el asa de una pesa o de un bolso)
    for x in range(10, marco.width, 12):
        for y in range(10, marco.height, 12):
            if min(relleno.getpixel((x, y))) >= 253:
                prueba = relleno.copy()
                ImageDraw.floodfill(prueba, (x, y), (255, 0, 255), thresh=30)
                nuevos = ImageChops.difference(prueba, relleno).convert("L").point(lambda v: 255 if v else 0).histogram()[255]
                if nuevos > marco.width * marco.height * 0.0005:
                    relleno = prueba
    mascara = ImageChops.difference(relleno, rosa).convert("L").point(lambda v: 255 if v else 0)
    mascara = mascara.filter(ImageFilter.MinFilter(3)).filter(ImageFilter.GaussianBlur(1))
    marco.putalpha(mascara)
    return marco.crop(mascara.getbbox())


def sin_logo(im, caja):
    """Cambia lo casi blanco de la zona por el color del producto que lo rodea."""
    zona = im.crop(caja)
    base = zona.convert("RGB")
    verde = base.getchannel("G")
    blanco = verde.point(lambda v: 255 if v > 165 else 0).filter(ImageFilter.MaxFilter(9))
    # Relleno: promedio de los vecinos que no son logo
    resto = ImageChops.multiply(ImageChops.invert(blanco), zona.getchannel("A").point(lambda v: 255 if v > 250 else 0))
    peso = resto.filter(ImageFilter.GaussianBlur(12))
    suma = Image.new("RGB", base.size)
    suma.paste(base, (0, 0), resto)
    canales = [ImageMath.lambda_eval(lambda a: a["convert"](a["min"](a["c"] * 255 / (a["p"] + 1), 255), "L"), c=c, p=peso)
               for c in suma.filter(ImageFilter.GaussianBlur(12)).split()]
    base.paste(Image.merge("RGB", canales), (0, 0), blanco.filter(ImageFilter.GaussianBlur(1)))
    base.putalpha(zona.getchannel("A"))
    im.paste(base, caja)
    return im


def prepara(par):
    nombre, foto = par
    articulo, n = foto.split(":")
    i = articulos[articulo][int(n)]
    im = Image.open(baja("images/original/" + imagenes[i], f"{CACHE}/o/{i}.jpg")).convert("RGB")
    if nombre in fondos:
        im = recorta(im)
        for x0, y0, x1, y1 in catalogo["retoques"].get(nombre, []):
            im = sin_logo(im, tuple(round(v) for v in (x0 * im.width, y0 * im.height, x1 * im.width, y1 * im.height)))
        if fondos[nombre]:
            # Portada de categoría: el producto centrado sobre un color
            lienzo = Image.new("RGB", (1500, 1200), fondos[nombre])
            f = min(900 / im.width, 860 / im.height)
            im = im.resize((round(im.width * f), round(im.height * f)), Image.LANCZOS)
            sombra = Image.new("L", lienzo.size, 0)
            sombra.paste(im.getchannel("A").point(lambda v: v * 0.28), ((1500 - im.width) // 2, (1200 - im.height) // 2 + 26))
            lienzo.paste("black", (0, 0), sombra.filter(ImageFilter.GaussianBlur(28)))
            lienzo.paste(im, ((1500 - im.width) // 2, (1200 - im.height) // 2 - 10), im)
            im = lienzo
        im.save(f"{DEMO}/images/{nombre}.webp", quality=78, method=6)
        return
    w, h = im.size
    esquinas = [im.getpixel((x, y)) for x in (3, w - 4) for y in (3, h - 4)]
    caja = ImageChops.difference(im, Image.new("RGB", im.size, "white")).convert("L").point(lambda v: 255 if v > 12 else 0).getbbox()
    blanco = sum(min(p) > 244 for p in esquinas)
    # La foto principal siempre se enmarca, aunque el producto roce el borde
    entero = nombre.endswith("-1") or caja and caja[0] > 4 and caja[1] > 4 and caja[2] < w - 4 and caja[3] < h - 4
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
        im.thumbnail((2000, 2000) if nombre in catalogo["extras"] else (1200, 1500), Image.LANCZOS)
    im.save(f"{DEMO}/images/{nombre}.webp", quality=70, method=6)


for viejo in glob.glob(f"{DEMO}/images/*"):
    os.remove(viejo)
with ThreadPoolExecutor(8) as ex:
    list(ex.map(prepara, trabajos.items()))
print(len(trabajos), "imágenes")
