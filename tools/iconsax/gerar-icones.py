#!/usr/bin/env python3
"""Gera .private/like-icons-iconsax.php com os ícones do Iconsax usados nas curtidas.

Os SVGs ficam guardados no próprio blog (nenhuma chamada a site externo na hora de mostrar).
Fonte: pacote npm oficial "iconsax" (versão grátis, licença MIT, https://iconsax.io).

Uso:
  npm pack iconsax && tar xzf iconsax-*.tgz          # cria ./package
  python3 tools/iconsax/gerar-icones.py ./package    # na raiz do repositório

Para trocar ou acrescentar um ícone, edite ICONES abaixo (nome igual ao do iconsax.io)
e, em .private/likes.php, a lista LIKE_ICONS.
"""
import json, re, sys, pathlib

ICONES = ['heart', 'star', 'like-1', 'lamp-on', 'flash', 'cup', 'medal-star', 'microphone-2',
          'book-open', 'teacher', 'dollar-circle', 'music', 'game', 'cpu', 'party-popper', 'weight']
ESTILOS = ['linear', 'bold']

def limpar(svg: str) -> str:
    """Tira o <svg>, o recorte <clipPath> (com id repetido na página) e troca o branco por currentColor."""
    corpo = re.sub(r'^\s*<svg[^>]*>|</svg>\s*$', '', svg.strip())
    corpo = re.sub(r'<defs>.*?</defs>', '', corpo, flags=re.S)
    corpo = re.sub(r'<g clip-path="[^"]*">', '', corpo)
    corpo = corpo.replace('</g>', '') if '<g' not in corpo else corpo
    corpo = re.sub(r'"(white|#fff|#FFF|#ffffff|#FFFFFF)"', '"currentColor"', corpo)
    corpo = re.sub(r'\s+', ' ', corpo).replace('> <', '><').strip()
    return corpo

def main() -> None:
    pacote = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else 'package')
    info = json.loads((pacote / 'package.json').read_text())
    manifesto = json.loads((pacote / 'dist/manifest.json').read_text())
    dados: dict = {}
    saida = {}
    for nome in ICONES:
        categoria = manifesto[nome]['category']
        if categoria not in dados:
            dados[categoria] = json.loads((pacote / f'dist/data/{categoria}.json').read_text())
        saida[nome] = {estilo: limpar(dados[categoria][nome][estilo]) for estilo in ESTILOS}
    linhas = ['<?php', 'declare(strict_types=1);',
              f'// GERADO por tools/iconsax/gerar-icones.py a partir do pacote npm iconsax {info["version"]} (licença {info["license"]}).',
              '// Não edite à mão: rode o script de novo. Iconsax: https://iconsax.io',
              'return [']
    for nome, estilos in saida.items():
        partes = ','.join(f"'{e}'=>'{s}'" for e, s in estilos.items())
        linhas.append(f" '{nome}'=>[{partes}],")
    linhas.append('];')
    destino = pathlib.Path('.private/like-icons-iconsax.php')
    destino.write_text('\n'.join(linhas) + '\n')
    print(f'{len(saida)} ícones gravados em {destino}')

if __name__ == '__main__':
    main()
