# Ícones da curtida (Iconsax)

Os ícones do botão de curtir vêm do [Iconsax](https://iconsax.io), versão grátis, pacote npm oficial `iconsax` (licença MIT, autor Iconsax). Eles ficam guardados no próprio blog, em `.private/like-icons-iconsax.php`, então nenhuma página chama site externo para mostrar um ícone.

- Antes de curtir aparece o estilo **linear** (contorno); depois, o **bold** (preenchido).
- A bola de futebol não existe no Iconsax grátis e foi desenhada no mesmo traço (`LIKE_BALL_SVG` em `.private/likes.php`).
- Para trocar ou acrescentar ícones: edite `ICONES` em `gerar-icones.py` e `LIKE_ICONS` em `.private/likes.php`, depois rode:

```bash
npm pack iconsax && mkdir -p /tmp/iconsax && tar xzf iconsax-*.tgz -C /tmp/iconsax
python3 tools/iconsax/gerar-icones.py /tmp/iconsax/package
```

Ícones Pro do Iconsax só podem ser baixados com a chave de API da conta (`npx iconsax sync --key ...`).
