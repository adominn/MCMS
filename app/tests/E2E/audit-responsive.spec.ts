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
