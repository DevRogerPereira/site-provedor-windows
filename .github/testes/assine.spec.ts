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

  // passa o carrossel ate um banner de imagem (o primeiro slide e o do aplicativo)
  await page.locator('#ini-slides .pagination .item').nth(1).click();
  const banner = page.locator('#ini-slides .slide.is-active:not(.slide-app) .caption > a');
  await expect(banner).toBeVisible();
  await page.waitForTimeout(1500);
  expect(await clicaEVeAConversa(page, banner)).toEqual({ numero: NUMERO, mensagem: GERAL });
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
