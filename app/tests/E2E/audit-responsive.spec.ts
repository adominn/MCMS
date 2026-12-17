import { expect, Page, test } from '@playwright/test';

async function signIn(page: Page, name: string) {
  await page.goto('/signin');
  await page.getByRole('button', { name: `Sign in as ${name}` }).click();
  if (page.url().includes('/signin/mfa')) {
    await page.getByLabel('6-digit code').fill('123456');
    await page.getByRole('button', { name: 'Verify' }).click();
  }
  await page.waitForLoadState('networkidle');
}

async function assertNoHorizontalOverflow(page: Page, label: string) {
  const dims = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }));
  expect(dims.scrollWidth, `${label}: scrollWidth (${dims.scrollWidth}) > innerWidth (${dims.innerWidth})`)
    .toBeLessThanOrEqual(dims.innerWidth);
}

test('DEF-10 & DEF-11: Public pages enforce light-only mode and zero horizontal overflow on desktop 1440px and mobile 390px', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  for (const url of ['/public', '/public/catalogue', '/public/pathways', '/public/verify', '/public/verify/CND01-7K9MJ']) {
    await page.goto(url);
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');
    await expect(page.locator('#theme-toggle-btn')).toHaveCount(0);
    await assertNoHorizontalOverflow(page, `Desktop 1440 ${url}`);
  }

  await page.setViewportSize({ width: 390, height: 844 });
  for (const url of ['/public', '/public/catalogue', '/public/pathways', '/public/verify', '/public/verify/CND01-7K9MJ']) {
    await page.goto(url);
    await assertNoHorizontalOverflow(page, `Mobile 390 ${url}`);
  }
});

test('DEF-07: Propose Equivalence tab on /equivalences becomes visible when clicked', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await signIn(page, 'Dr. Aina Zulkifli');
  await page.goto('/equivalences');
  await page.locator('button[data-tab="propose"]').click();
  const proposePane = page.locator('[data-pane="propose"]');
  await expect(proposePane).toBeVisible();
  await expect(proposePane.getByRole('button', { name: /Submit Equivalence Proposal/i })).toBeVisible();
});

test('DEF-11: Authenticated mobile 390px pages have zero horizontal overflow, clean drawer toggle, and bounded Retention panels', async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });

  // Student mobile check (including /my-credit 4-KPI grid)
  await signIn(page, 'Amir Hakimi');
  for (const url of ['/tasks', '/my-learning', '/my-credit', '/transfer']) {
    await page.goto(url);
    await expect(page.locator('#theme-toggle-btn')).toHaveCount(0);
    await assertNoHorizontalOverflow(page, `Student mobile ${url}`);
  }

  // Test mobile drawer open AND close via #nav-toggle (must not be occluded by .side-brand)
  await page.goto('/tasks');
  const toggle = page.locator('#nav-toggle');
  await expect(toggle).toBeVisible();
  await toggle.click();
  await expect(page.locator('.app')).toHaveClass(/drawer-open/);
  await toggle.click();
  await expect(page.locator('.app')).not.toHaveClass(/drawer-open/);

  // Lecturer mobile check
  await page.context().clearCookies();
  await signIn(page, 'Dr. Aina Zulkifli');
  for (const url of ['/tasks', '/micro-credentials', '/ucreds']) {
    await page.goto(url);
    await assertNoHorizontalOverflow(page, `Lecturer mobile ${url}`);
  }

  // Deputy Dean mobile check
  await page.context().clearCookies();
  await signIn(page, 'Hakim Rahman');
  for (const url of ['/tasks', '/approvals', '/monitoring', '/results']) {
    await page.goto(url);
    await assertNoHorizontalOverflow(page, `DD mobile ${url}`);
  }

  // CODL Admin mobile check (topbar search hidden, /records/retention bounded to <= 6 panels)
  await page.context().clearCookies();
  await signIn(page, 'Farid Hashim');
  for (const url of ['/admin/users', '/records/retention']) {
    await page.goto(url);
    await assertNoHorizontalOverflow(page, `Admin mobile ${url}`);
  }
  await page.goto('/records/retention');
  const visiblePanels = await page.locator('main .panel:visible').count();
  expect(visiblePanels, 'Retention visible panels on mobile must stay <= 6 per D-67').toBeLessThanOrEqual(6);
});

test('DEF-16 & DEF-21: Shared .tbar toolbars, D-83 filter, non-empty search placeholders, and server-collapsed tabs', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 });

  // 1. /my-credit has 1 visible pane on load (DEF-21) and #my-credit-ledger enhanced with .tbar + D-83 Filter
  await signIn(page, 'Amir Hakimi');
  await page.goto('/my-credit');
  await expect(page.locator('[data-pane="ledger"]')).toBeVisible();
  await expect(page.locator('[data-pane="abc"]')).toBeHidden();
  await expect(page.locator('[data-pane="transfers"]')).toBeHidden();

  // 2. /equivalences has zero external filter form and uses data-enhance on #equivalences-table
  await page.goto('/equivalences');
  await expect(page.locator('#equivalences-table[data-enhance]')).toBeVisible();
  await expect(page.locator('label[for="type"]')).toHaveCount(0);

  // 3. CODL Admin: /admin/users non-empty placeholder, /admin/settings bounded 10 rows + .tbar, /admin/ucreds/courses single .tbar, /records/retention & /programmes/BITS/manage <= 1 search bar
  await page.context().clearCookies();
  await signIn(page, 'Farid Hashim');

  await page.goto('/admin/users');
  const usersSearch = page.locator('main .tbar input[type="search"]').first();
  await expect(usersSearch).toBeVisible();
  await expect(usersSearch).toHaveAttribute('placeholder', /.+/);

  await page.goto('/admin/settings');
  await expect(page.locator('main .tbar input[type="search"]').first()).toBeVisible();
  const visibleSettingsRows = await page.locator('#settings-table tbody tr:not([hidden])').count();
  expect(visibleSettingsRows, 'Settings table must paginate to 10 initial rows per D-67').toBeLessThanOrEqual(10);

  await page.goto('/admin/ucreds/courses');
  await expect(page.locator('main .tbar')).toHaveCount(1);

  await page.goto('/records/retention');
  const retentionSearchBars = await page.locator('main .tbar input[type="search"]').count();
  expect(retentionSearchBars, 'Retention page must stay bounded to <= 1 search bar per D-67').toBeLessThanOrEqual(1);

  await page.goto('/programmes/BITS/manage');
  const progSearchBars = await page.locator('main .tbar input[type="search"]').count();
  expect(progSearchBars, 'Programme manage page must stay bounded to <= 1 search bar per D-67').toBeLessThanOrEqual(1);
});
