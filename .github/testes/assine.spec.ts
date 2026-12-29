import { test, expect, type Locator, type Page } from '@playwright/test';

// Clique de verdade em cada botao de assinatura. A ida ao WhatsApp e interceptada: conferimos
// o endereco que ele receberia, sem abrir conversa com o atendimento.
const NUMERO = '/553730161212';
const GERAL = 'Vim pelo site da LinkNet e quero saber dos planos';

async function abreSite(page: Page, caminho = '/divinopolis') {
  await page.context().route(/https:\/\/wa\.me\//, (r) => r.fulfill({ contentType: 'text/html', body: 'whatsapp' }));
  await page.goto(caminho, { waitUntil: 'load' });
  // o aviso de cookies cobre o pe da tela; some so aqui, sem aceitar nada pelo visitante
  await page.locator('#cookie').evaluateAll((l) => l.forEach((e) => ((e as HTMLElement).style.display = 'none')));
}

async function clicaEVeAConversa(page: Page, botao: Locator) {
  const [aba] = await Promise.all([page.context().waitForEvent('page', { timeout: 15_000 }), botao.click()]);
  await aba.waitForURL(/wa\.me/);
  const url = new URL(aba.url());
  await aba.close();
  return { numero: url.pathname, mensagem: url.searchParams.get('text') };
}

// passa o carrossel, pela seta, ate um banner de imagem (o primeiro slide e o do aplicativo)
async function passaParaUmBanner(page: Page) {
  await page.locator('#ini-slides .arrow.next').click();
  await expect(page.locator('#ini-slides .slide.is-active:not(.slide-app) .caption > a')).toBeVisible();
  await page.waitForTimeout(1500);
  const area = await page.locator('#ini-slides .slideshow').boundingBox();
  if (!area) throw new Error('carrossel sem tamanho');
  return area;
}

test('CA-01 CA-02 cada "Assine ja" abre o WhatsApp com o plano do proprio card', async ({ page }) => {
  await abreSite(page);
  const cards = page.locator('#ini-planos li');
  const total = await cards.count();
  expect(total).toBeGreaterThan(1); // sem dois cards diferentes o teste nao provaria nada
  const vistas = new Set<string>();
  for (let i = 0; i < total; i++) {
    const card = cards.nth(i);
    const mega = (await card.locator('.pln-li-mega').innerText()).replace(/\D/g, '');
    const empresa = /empresas/i.test(await card.locator('.pln-li-tag').innerText());
    const frase = `Vim pelo site da LinkNet e quero o plano ${empresa ? 'empresarial ' : ''}${mega} Mega`;
    const r = await clicaEVeAConversa(page, card.locator('.pln-li-assine'));
    console.log(`   ${mega}${empresa ? ' empresas' : ''} -> ${r.mensagem}`);
    expect(r).toEqual({ numero: NUMERO, mensagem: frase });
    vistas.add(frase);
  }
  expect(vistas.size).toBe(total); // nenhuma frase repetida: o atendente sempre sabe qual plano e
});

test('CA-01 nenhum ponto do card de plano leva ao formulario', async ({ page }) => {
  await abreSite(page);
  const links = page.locator('#ini-planos li a');
  expect(await links.count()).toBeGreaterThan(10);
  const hrefs = await links.evaluateAll((l) => l.map((a) => (a as HTMLAnchorElement).href));
  expect(hrefs.filter((h) => !h.startsWith('https://wa.me/553730161212?text='))).toEqual([]);
  const r = await clicaEVeAConversa(page, page.locator('#ini-planos li').first().locator('.pln-li-mega'));
  expect(r.mensagem).toMatch(/quero o plano \d+ Mega$/);
});

test('CA-03 botao "Assine" sem plano e banner abrem a conversa geral', async ({ page, isMobile }) => {
  await abreSite(page);
  if (isMobile) {
    // no celular o "Assine ja" mora na janela Contratos
    await page.evaluate(() => ((document.querySelector('.nav-contratos') as HTMLElement).style.display = 'block'));
  }
  const botao = page.locator(isMobile ? '.nav-contratos .nav-flt-rdp-assine' : '.cbl-li-assine');
  expect(await clicaEVeAConversa(page, botao)).toEqual({ numero: NUMERO, mensagem: GERAL });
  if (isMobile) await page.evaluate(() => ((document.querySelector('.nav-contratos') as HTMLElement).style.display = 'none'));

  // o "Assine agora" desenhado na arte: 27% da largura e, na altura, 83% no celular e 86% no PC
  const area = await passaParaUmBanner(page);
  const [aba] = await Promise.all([
    page.context().waitForEvent('page', { timeout: 10_000 }),
    isMobile
      ? page.touchscreen.tap(area.x + area.width * 0.27, area.y + area.height * 0.83)
      : page.mouse.click(area.x + area.width * 0.27, area.y + area.height * 0.86),
  ]);
  await aba.waitForURL(/wa\.me/);
  expect(new URL(aba.url()).searchParams.get('text')).toBe(GERAL);
});

test('CA-03 o banner inteiro leva ao WhatsApp: so as setas (e, no PC, os tracos) ficam de fora', async ({ page, isMobile }) => {
  await abreSite(page);
  const area = await passaParaUmBanner(page);
  const pontos = await page.evaluate((a) => {
    const c = { whatsapp: 0, seta: 0, traco: 0, morto: 0 };
    for (let i = 1; i < 40; i++) for (let j = 1; j < 40; j++) {
      const [x, y] = [a.x + (a.width * i) / 40, a.y + (a.height * j) / 40];
      const e = document.elementFromPoint(x, y);
      if (!e || !e.closest('#ini-slides .slideshow')) continue; // cabecalho e botoes flutuantes por cima
      const link = e.closest('a') as HTMLAnchorElement | null;
      if (link?.href.startsWith('https://wa.me/')) c.whatsapp++;
      else if (e.closest('.arrow')) c.seta++;
      else if (e.closest('.pagination .item')) c.traco++;
      else if (e.closest('.pagination')) c.morto++;
    }
    return c;
  }, area);
  console.log('   ', JSON.stringify(pontos));
  expect(pontos.whatsapp).toBeGreaterThan(400);
  expect(pontos.morto).toBe(0);
  if (isMobile) expect(pontos.traco).toBe(0);
});

test('CA-06 controle: o formulario continua no ar, no pe da home e nos links antigos', async ({ page }) => {
  for (const caminho of ['/divinopolis', '/divinopolis/assine/', '/divinopolis/assine/inicial/328c07']) {
    await abreSite(page, caminho);
    await expect(page.locator('#cadastro #form #input_nome')).toBeVisible();
    await expect(page.locator('#cadastro #enviar')).toHaveText('Continuar');
  }
  await expect(page.locator('#plano_id')).toHaveValue(/PLANO 800 MEGA/);
});

test('as paginas de campanha /oferta e /planos continuam no ar, com todas as imagens', async ({ page }) => {
  // sem o Tag Manager: o teste nao pode contar como visita da campanha
  await page.route(/googletagmanager|google-analytics|doubleclick/, (r) => r.abort());
  for (const caminho of ['/oferta/', '/planos/']) {
    const r = await page.goto(caminho, { waitUntil: 'load' });
    expect(r?.status()).toBe(200);
    await expect(page).toHaveTitle(/LinkNet/);
    const imagens = await page.locator('img').evaluateAll((l) => [...new Set(l.map((i) => (i as HTMLImageElement).currentSrc || (i as HTMLImageElement).src))].filter((u) => u.startsWith('http')));
    expect(imagens.length).toBeGreaterThan(5);
    const quebradas: string[] = [];
    for (const u of imagens) if (!(await page.request.get(u)).ok()) quebradas.push(u);
    expect(quebradas).toEqual([]);
  }
});

test('a configuracao do servidor nao fica publica', async ({ page }) => {
  const r = await page.request.get('/phpinfo.php');
  expect(r.status()).toBe(404);
  expect(await r.text()).not.toContain('PHP Version');
  expect((await page.request.get('/divinopolis')).status()).toBe(200); // controle: o site em si responde
});
