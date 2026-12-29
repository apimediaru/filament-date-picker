const { test, expect } = require('playwright/test')

test.use({
    baseURL: process.env.BASE_URL || 'http://127.0.0.1:8000',
    timezoneId: 'Europe/Helsinki',
    locale: 'ru-RU',
})

const button = (root, name) => root.getByRole('button', { name, exact: true })
const input = (page, id) => page.locator('input[id$=".' + id + '"]')
const field = (page, id) => page.locator('.fi-date-editor').filter({ has: input(page, id) })

async function type(page, id, digits) {
    const editor = input(page, id)
    await editor.click()
    await editor.pressSequentially(digits)
    await editor.press('Tab')
}

async function openReminderExample(page, digits = '150120271215') {
    await page.goto('/examples?wheels=1')
    const picker = field(page, 'reminder')
    const trigger = button(picker, 'Открыть календарь')
    await expect(trigger).toHaveAttribute('aria-expanded', 'false')
    await type(page, 'reminder', digits)

    return { picker, trigger }
}

async function controlShortcutResponses(page) {
    const calls = []
    const waiting = []
    let read = 0
    await page.route('**/livewire-*/update', async route => {
        const request = route.request()
        const call = request.postDataJSON().components.flatMap(component => component.calls)
            .find(call => call.params[1] === 'resolveLiveShortcuts')
        if (!call) return route.continue()

        let upstream
        const entry = {
            args: call.params[2],
            abort: () => route.abort('failed'),
            unavailable: () => route.fulfill({ status: 503, body: 'Temporarily unavailable' }),
            fetch: () => upstream ??= route.fetch(),
            respond: async () => {
                const response = await entry.fetch()
                expect(response.ok()).toBe(true)
                await route.fulfill({ response })
            },
        }
        calls.push(entry)
        waiting[calls.length - 1]?.(entry)
    })

    return {
        calls,
        next: () => {
            const index = read++
            return calls[index] ?? new Promise(resolve => { waiting[index] = resolve })
        },
    }
}

test.beforeEach(async ({ page }) => {
    await page.goto('/examples')
    // Wait for Alpine's lazy-loaded editor before sending the first key.
    await expect(button(field(page, 'favorite'), 'Открыть календарь')).toHaveAttribute('aria-expanded', 'false')
})

test('calendar navigates months and years, then selects an adjacent day', async ({ page }) => {
    await type(page, 'favorite', '15012027')
    await expect(input(page, 'favorite')).toHaveValue('15.01.2027')
    const picker = field(page, 'favorite')
    await button(picker, 'Открыть календарь').click()
    await expect(picker.getByRole('gridcell')).toHaveCount(42)
    await picker.getByRole('button', { name: /Выбрать месяц/ }).click()
    await button(picker, 'Выбрать год, 2027').click()
    await button(picker, '2028').click()
    await button(picker, 'февраль 2028').click()
    await picker.locator('[data-date="2028-03-01"]').click()
    await expect(input(page, 'favorite')).toHaveValue('01.03.2028')
    await button(field(page, 'limited'), 'Открыть календарь').click()
    await expect(button(page, 'Вчера')).toBeDisabled()
    await expect(button(page, 'Послезавтра')).toBeDisabled()
})

test('manual entry rejects impossible days and accepts a pasted leap day', async ({ page }) => {
    await type(page, 'favorite', '29022027')
    const editor = input(page, 'favorite')
    await expect(editor).toHaveJSProperty('validationMessage', 'Такой даты нет. Проверьте день, месяц и год.')
    await editor.evaluate(el => {
        const clipboardData = new DataTransfer()
        clipboardData.setData('text/plain', '29.02.2028')
        el.dispatchEvent(new ClipboardEvent('paste', { clipboardData, bubbles: true, cancelable: true }))
    })
    await expect(editor).toHaveValue('29.02.2028')
    await button(page, 'Проверить значения').click()
    await expect(page.locator('dd')).toHaveText('2028-02-29')
})

async function moscowRenderDate(page) {
    const response = await page.reload()
    return new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Moscow', dateStyle: 'short' })
        .format(new Date(await response.headerValue('date')))
}

function dateLabel(iso) {
    return iso.split('-').reverse().join('.')
}

test('date shortcuts stay fixed across Moscow midnight without Livewire requests', async ({ page }) => {
    const renderedDay = await moscowRenderDate(page)
    const nextMidnight = new Date(renderedDay + 'T21:00:00Z')
    const requests = []
    page.on('request', request => {
        if (request.method() === 'POST') requests.push(request.url())
    })

    const picker = field(page, 'favorite')
    for (const offset of [-60000, 60000]) {
        await page.clock.setFixedTime(new Date(+nextMidnight + offset))
        await button(picker, 'Открыть календарь').click()
        await button(picker, 'Сегодня').click()
        await expect(input(page, 'favorite')).toHaveValue(dateLabel(renderedDay))
        await expect(picker.getByRole('dialog')).toBeHidden()
    }
    expect(requests).toEqual([])
})

test('the server-rendered Today shortcut uses the Moscow day before UTC midnight', async ({ page }) => {
    await page.setExtraHTTPHeaders({ 'X-Workbench-Shortcut-Clock': 'midnight' })
    await page.clock.setFixedTime(new Date('2027-01-15T21:15:00Z'))
    await page.reload()
    const picker = field(page, 'favorite')
    await button(picker, 'Открыть календарь').click()
    await button(picker, 'Сегодня').click()
    await expect(input(page, 'favorite')).toHaveValue('16.01.2027')
})

test('opening an empty live TimePicker leaves its wheels unchosen', async ({ page }) => {
    await page.setExtraHTTPHeaders({ 'X-Workbench-Shortcut-Clock': 'wheels' })
    await page.clock.setFixedTime(new Date('2027-01-15T10:14:47Z'))
    await page.goto('/examples?shortcutChecks=1')
    const picker = field(page, 'draft_clock')
    const network = await controlShortcutResponses(page)
    await expect(button(picker, 'Выбрать время')).toHaveAttribute('aria-expanded', 'false')
    await button(picker, 'Выбрать время').click()
    const opened = await network.next()
    expect(opened.args.draft).toEqual({ date: null, time: null })
    await opened.respond()

    const shortcut = button(picker, 'Через час')
    await expect(shortcut).toHaveAccessibleDescription('11:14')
    await expect(shortcut).toBeDisabled()
    await shortcut.click({ force: true })
    expect(network.calls).toHaveLength(1)
    await expect(input(page, 'draft_clock')).toHaveValue('')
})

test('live step changes disable and re-enable a shortcut while its panel stays mounted', async ({ page }) => {
    await page.goto('/examples?shortcutChecks=1')
    const picker = field(page, 'live_clock')
    const network = await controlShortcutResponses(page)
    const trigger = button(picker, 'Выбрать время')
    await expect(trigger).toHaveAttribute('aria-expanded', 'false')
    await trigger.click()
    await (await network.next()).respond()
    const action = button(picker, '10:07')
    await expect(action).toBeEnabled()

    const phase = page.getByLabel('Порядок', { exact: true })
    // Update the pending form state without clicking outside the panel or remounting it.
    await phase.selectOption('limited')
    await action.click()
    await (await network.next()).respond()
    await expect(action).toBeDisabled()
    await expect(trigger).toHaveAttribute('aria-expanded', 'true')

    await phase.selectOption('first')
    await picker.getByRole('spinbutton', { name: 'Минуты' }).press('ArrowDown')
    await (await network.next()).respond()
    await expect(action).toBeEnabled()
    await action.click()
    await (await network.next()).respond()
    await (await network.next()).respond()
    await expect(action).toHaveAttribute('aria-pressed', 'true')
    await button(picker, 'Готово').click()
    await expect(input(page, 'live_clock')).toHaveValue('10:07')
})

test('a delayed same-label click follows the action when the server reorders the list', async ({ page }) => {
    await page.goto('/examples?shortcutChecks=1')
    const picker = field(page, 'reorder_clock')
    const network = await controlShortcutResponses(page)
    const trigger = button(picker, 'Выбрать время')
    await expect(trigger).toHaveAttribute('aria-expanded', 'false')
    await trigger.click()
    await (await network.next()).respond()
    const actions = button(picker, '08:00')
    await expect(actions).toHaveCount(2)
    await expect(actions.first()).toHaveAccessibleDescription('09:00')
    await page.getByLabel('Порядок', { exact: true }).selectOption('reversed')
    await actions.first().click()
    const clicked = await network.next()
    await clicked.fetch()
    await expect(actions.first()).toBeDisabled()
    await clicked.respond()
    await (await network.next()).respond()

    await expect(actions.first()).toHaveAccessibleDescription('08:00')
    await expect(actions.first()).toHaveAttribute('aria-pressed', 'false')
    await expect(actions.last()).toHaveAccessibleDescription('09:00')
    await expect(actions.last()).toHaveAttribute('aria-pressed', 'true')
    await button(picker, 'Готово').click()
    await expect(input(page, 'reorder_clock')).toHaveValue('09:00')
})

test('the Workbench priority controls available deadlines and previews the date selected for extension', async ({ page }) => {
    const picker = field(page, 'priority_deadline')
    const trigger = button(picker, 'Открыть календарь')
    await type(page, 'priority_deadline', '150120272330')
    await trigger.click()
    const extend = button(picker, 'Продлить выбранный срок на один день')
    await expect(extend).toHaveAccessibleDescription('16.01.2027, 23:30')
    await expect(button(picker, 'Через 30 минут')).toHaveCount(0)
    await button(picker, 'Отмена').click()

    await page.getByLabel('Приоритет', { exact: true }).selectOption('urgent')
    await trigger.click()
    await expect(button(picker, 'Через 30 минут')).toBeEnabled()
    await extend.focus()
    await page.keyboard.press('Enter')
    await expect(extend).toHaveAccessibleDescription('17.01.2027, 23:30')
    await button(picker, 'Готово').click()
    await expect(input(page, 'priority_deadline')).toHaveValue('16.01.2027 23:30')
    await button(page, 'Проверить значения').click()
    await expect(page.locator('.demo-result dd')).toHaveText('2027-01-16 20:30:00')
})

test('live shortcuts send one request per open and click and keep the draft until confirmation', async ({ page }) => {
    const { picker, trigger } = await openReminderExample(page)

    const calls = []
    const updates = []
    page.on('request', request => {
        if (request.method() !== 'POST') return
        for (const component of request.postDataJSON().components) {
            calls.push(...component.calls)
            updates.push(component.updates)
        }
    })

    await trigger.click()
    await expect(button(picker, 'Продлить на день')).toHaveAccessibleDescription(/16 янв(?: 2027)? 12:15/)
    expect(calls).toHaveLength(1)
    const atSix = button(picker, 'В 18:00')
    await expect(atSix).toHaveAccessibleDescription('18:00')
    await atSix.click()
    await expect(atSix).toHaveAttribute('aria-pressed', 'true')
    await expect(button(picker, '18:00')).toBeVisible()
    await button(picker, 'Продлить на день').click()
    await expect(button(picker, '16 янв. 2027')).toBeVisible()
    await expect(button(picker, 'Продлить на день')).toHaveAccessibleDescription(/17 янв(?: 2027)? 18:00/)
    await expect(input(page, 'reminder')).toHaveValue('15.01.2027 12:15')
    await button(picker, 'Отмена').click()
    await expect(input(page, 'reminder')).toHaveValue('15.01.2027 12:15')
    expect(calls.map(call => call.method)).toEqual(Array(5).fill('callSchemaComponentMethod'))
    expect(updates.slice(1)).toEqual([{}, {}, {}, {}])
    expect(calls[3].params[2]).toEqual({
        id: expect.any(String),
        draft: { date: '2027-01-15', time: '18:00' },
    })
})

test('a late shortcut response cannot replace a newer draft, previews or highlights', async ({ page }) => {
    await page.clock.install()
    const { picker, trigger } = await openReminderExample(page)
    const network = await controlShortcutResponses(page)
    const atSix = button(picker, 'В 18:00')
    const extend = button(picker, 'Продлить на день')
    await trigger.click()
    await (await network.next()).respond()
    await expect(extend).toHaveAccessibleDescription(/16 янв(?: 2027)? 12:15/)
    const oldLunch = picker.getByRole('button', { name: /15 января.*12:15/ })
    await expect(oldLunch).toHaveAttribute('aria-pressed', 'true')
    await extend.click()
    const old = await network.next()
    expect(old.args).toMatchObject({ id: expect.any(String), draft: { date: '2027-01-15', time: '12:15' } })
    await old.fetch()

    await picker.locator('[data-date="2027-01-20"]').click()
    const fresh = await network.next()
    expect(fresh.args).toEqual({ id: null, draft: { date: '2027-01-20', time: '12:15' } })
    await fresh.respond()
    await expect(extend).toHaveAccessibleDescription(/21 янв(?: 2027)? 12:15/)
    await expect(extend).toBeEnabled()
    const newLunch = picker.getByRole('button', { name: /20 января.*12:15/ })
    await expect(newLunch).toHaveAttribute('aria-pressed', 'true')
    await expect(oldLunch).toBeHidden()

    await old.respond()
    // Let Livewire process the late response before inspecting the final draft.
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    await expect(extend).toHaveAccessibleDescription(/21 янв(?: 2027)? 12:15/)
    await expect(extend).toHaveAttribute('aria-pressed', 'false')
    await expect(atSix).toHaveAttribute('aria-pressed', 'false')
    await expect(newLunch).toHaveAttribute('aria-pressed', 'true')
    await expect(input(page, 'reminder')).toHaveValue('15.01.2027 12:15')
    await page.clock.fastForward(30_000)
    expect(network.calls).toHaveLength(3)
    await button(picker, 'Готово').click()
    await expect(input(page, 'reminder')).toHaveValue('20.01.2027 12:15')
    await page.clock.fastForward(30_000)
    expect(network.calls).toHaveLength(3)
})

test('changing a live draft rechecks unavailable and hidden shortcuts', async ({ page }) => {
    const { picker, trigger } = await openReminderExample(page, '260320101215')
    const network = await controlShortcutResponses(page)
    const overnight = button(picker, 'Ночная смена')
    const lunch = picker.getByRole('button', { name: /26 марта.*12:15/ })
    await trigger.click()
    await (await network.next()).respond()
    await expect(overnight).toBeEnabled()
    await expect(lunch).toBeVisible()
    await lunch.click()
    const old = await network.next()
    await old.fetch()

    await picker.locator('[data-date="2010-03-28"]').click()
    await (await network.next()).respond()
    await expect(overnight).toBeDisabled()
    await expect(lunch).toBeHidden()
    await old.respond()
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    await expect(button(picker, 'Продлить на день')).toHaveAccessibleDescription(/29 мар(?:\.?) 2010 12:15/)
    await expect(lunch).toBeHidden()
    await expect(overnight).toBeDisabled()
    await button(picker, 'Готово').click()
    await expect(input(page, 'reminder')).toHaveValue('28.03.2010 12:15')
    expect(network.calls).toHaveLength(3)
})

test('cancel and reopen ignores a pending action from the previous opening', async ({ page }) => {
    const { picker, trigger } = await openReminderExample(page)
    const network = await controlShortcutResponses(page)
    const atSix = button(picker, 'В 18:00')
    const extend = button(picker, 'Продлить на день')
    await trigger.click()
    await (await network.next()).respond()
    await extend.click()
    const old = await network.next()
    await old.fetch()
    await button(picker, 'Отмена').click()
    await expect(input(page, 'reminder')).toHaveValue('15.01.2027 12:15')
    await trigger.click()
    const reopened = await network.next()
    expect(reopened.args).toEqual({ id: null, draft: old.args.draft })
    await reopened.respond()
    await expect(atSix).toBeEnabled()

    await old.respond()
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    await expect(extend).toHaveAccessibleDescription(/16 янв(?: 2027)? 12:15/)
    await expect(extend).toHaveAttribute('aria-pressed', 'false')
    await expect(button(picker, '15 янв. 2027')).toBeVisible()
    await expect(input(page, 'reminder')).toHaveValue('15.01.2027 12:15')
    expect(network.calls).toHaveLength(3)
})

test('a late response cannot restore an older committed form value', async ({ page }) => {
    const { picker, trigger } = await openReminderExample(page)
    const network = await controlShortcutResponses(page)
    await trigger.click()
    await (await network.next()).respond()
    await button(picker, 'Продлить на день').click()
    const old = await network.next()
    await old.fetch()
    await button(picker, 'Отмена').click()
    await input(page, 'reminder').fill('20.01.2027 12:15')
    await trigger.click()
    await (await network.next()).respond()
    await expect(button(picker, 'Продлить на день')).toHaveAccessibleDescription(/21 янв(?: 2027)? 12:15/)
    await old.respond()
    await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
    await expect(input(page, 'reminder')).toHaveValue('20.01.2027 12:15')
})

test('pending shortcut clicks are suppressed and a failed request can be retried', async ({ page }) => {
    const { picker, trigger } = await openReminderExample(page)
    const network = await controlShortcutResponses(page)
    const extend = button(picker, 'Продлить на день')
    const pending = picker.getByRole('status', { name: 'Обновление быстрых действий' })
    await trigger.click()
    await expect(pending).toBeVisible()
    await (await network.next()).respond()
    await picker.locator('[data-date="2027-01-20"]').click()
    await (await network.next()).respond()
    await extend.click()
    const failed = await network.next()
    await expect(pending).toBeVisible()
    await expect(extend).toBeDisabled()
    await extend.dispatchEvent('click')
    await failed.abort()
    await expect(picker.getByText('Не удалось обновить быстрые действия.')).toBeVisible()
    await expect(pending).toBeHidden()
    await expect(input(page, 'reminder')).toHaveValue('15.01.2027 12:15')
    await expect(button(picker, '20 янв. 2027')).toBeVisible()

    await button(picker, 'Повторить').click()
    const unavailable = await network.next()
    expect(unavailable.args).toEqual(failed.args)
    await unavailable.unavailable()
    await expect(button(picker, 'Повторить')).toBeVisible()
    await button(picker, 'Повторить').click()
    const retry = await network.next()
    expect(retry.args).toEqual(failed.args)
    await retry.respond()
    await (await network.next()).respond()
    await expect(extend).toHaveAccessibleDescription(/22 янв(?: 2027)? 12:15/)
    await button(picker, 'Готово').click()
    await expect(input(page, 'reminder')).toHaveValue('21.01.2027 12:15')
    expect(network.calls).toHaveLength(6)
})

test('in a Helsinki browser only the Moscow timestamp shifts to UTC', async ({ page }) => {
    await page.clock.setFixedTime(new Date('2027-01-14T21:15:00Z'))
    const picker = field(page, 'favorite')
    await button(picker, 'Открыть календарь').click()
    const today = picker.locator('[aria-current="date"]')
    await expect(today).toHaveAttribute('data-date', '2027-01-15')
    await today.click()
    await expect(input(page, 'favorite')).toHaveValue('15.01.2027')
    await type(page, 'midnight', '150120270030')
    await type(page, 'plain', '0030')
    await button(page, 'Проверить значения').click()
    await expect(page.locator('dd')).toHaveText(['2027-01-15', '2027-01-14 21:30', '00:30'])
    await button(page, 'Сбросить').click()
    await expect(input(page, 'midnight')).toHaveValue('')
})

test('a Moscow DST gap blocks a time shortcut and rejects typed input', async ({ page }) => {
    // Moscow still advanced its clocks in 2010.
    await page.goto('/examples?wheels=1')
    const picker = field(page, 'meeting')
    await expect(button(picker, 'Открыть календарь')).toHaveAttribute('aria-expanded', 'false')
    await type(page, 'meeting', '280320100330')
    await button(picker, 'Открыть календарь').click()
    await expect(button(picker, 'В 02:30')).toBeDisabled()
    await expect(button(picker, 'В 18:30')).toBeEnabled()
    await button(picker, 'Открыть календарь').press('Escape')

    const editor = input(page, 'meeting')
    await editor.fill('28.03.2010 02:30')
    await expect(editor).toHaveJSProperty('validationMessage', 'Такого местного времени нет. Выберите другое время.')
    await editor.fill('28.03.2010 03:30')
    await expect(editor).toHaveJSProperty('validationMessage', '')
})

test('date and time shortcuts remain visible at and outside their field limits', async ({ page }) => {
    const date = field(page, 'limited')
    await button(date, 'Открыть календарь').click()
    for (const label of ['Вчера', 'Послезавтра', 'Через восемь дней']) {
        await expect(button(date, label)).toBeVisible()
        await expect(button(date, label)).toBeDisabled()
    }
    await expect(button(date, 'Сегодня')).toBeEnabled()
    await expect(button(date, 'Через неделю')).toBeEnabled()
    await button(date, 'Открыть календарь').press('Escape')

    const time = field(page, 'quarter')
    await button(time, 'Выбрать время').click()
    for (const label of ['08:45', '18:00', '12:01']) {
        await expect(button(time, label)).toBeVisible()
        await expect(button(time, label)).toBeDisabled()
    }
    await expect(button(time, '09:15')).toBeEnabled()
    await button(time, '17:45').click()
    await button(time, 'Готово').click()
    await expect(input(page, 'quarter')).toHaveValue('17:45')
})

test('Berlin deadline shortcuts recheck gaps and limits in either selection order', async ({ page }) => {
    await page.goto('/examples?wheels=1')
    const picker = field(page, 'berlin')
    const open = button(picker, 'Открыть календарь')
    const day = button(picker, '28 марта')
    const gap = button(picker, 'В 02:30')
    const early = button(picker, 'В 01:15')
    const done = button(picker, 'Готово')
    const editor = input(page, 'berlin')

    await open.click()
    await expect(button(picker, '28 марта в 02:30')).toBeVisible()
    await expect(button(picker, '28 марта в 02:30')).toBeDisabled()
    await expect(button(picker, '29 марта')).toBeDisabled()
    await expect(gap).toBeEnabled()
    await expect(early).toBeEnabled()
    await day.click()
    await expect(gap).toBeDisabled()
    await expect(early).toBeDisabled()
    // Dispatch even though the browser would block a normal click.
    await gap.dispatchEvent('click')
    await expect(button(picker, 'Время')).toBeVisible()
    await expect(done).toBeDisabled()
    await expect(editor).toHaveValue('')
    await button(picker, 'Отмена').click()

    for (const blockedTime of [gap, early]) {
        await open.click()
        await blockedTime.click()
        await expect(day).toBeDisabled()
        await day.dispatchEvent('click')
        await expect(button(picker, 'Дата')).toBeVisible()
        await expect(done).toBeDisabled()
        await button(picker, 'В 03:30').click()
        await expect(day).toBeEnabled()
        await day.click()
        await expect(editor).toHaveValue('')
        await done.click()
        await expect(editor).toHaveValue('28.03.2027 03:30')
        await button(picker, 'Очистить').click()
    }
})

test('time and day shortcuts can be combined from empty in either order', async ({ page }) => {
    const renderedDay = await moscowRenderDate(page)
    const tomorrow = new Date(Date.parse(renderedDay) + 86400000).toISOString().slice(0, 10)
    const picker = field(page, 'separate')

    for (const shortcuts of [['В 18:00', 'Завтра'], ['Завтра', 'В 18:00']]) {
        await button(picker, 'Открыть календарь').click()
        await button(picker, shortcuts[0]).click()
        await expect(button(picker, 'Готово')).toBeDisabled()
        await expect(button(picker, shortcuts[0])).toHaveAttribute('aria-pressed', 'true')
        await expect(button(picker, shortcuts[1])).toHaveAttribute('aria-pressed', 'false')
        await button(picker, shortcuts[1]).click()
        for (const name of shortcuts) {
            await expect(button(picker, name)).toHaveAttribute('aria-pressed', 'true')
        }
        await expect(input(page, 'separate')).toHaveValue('')
        await button(picker, 'Готово').click()
        await expect(input(page, 'separate')).toHaveValue(dateLabel(tomorrow) + ' 18:00')
        await button(picker, 'Очистить').click()
    }
})

test('previews describe the keyboard control and matches follow manual input and a static two-hour shift', async ({ page }) => {
    const renderedDay = await moscowRenderDate(page)
    const tomorrow = new Date(Date.parse(renderedDay) + 86400000).toISOString().slice(0, 10)
    await type(page, 'separate', dateLabel(tomorrow).replaceAll('.', '') + '0000')
    await page.clock.setFixedTime(new Date('2030-01-15T12:00:00Z'))
    const picker = field(page, 'separate')
    await button(picker, 'Открыть календарь').click()
    await expect(button(picker, 'Завтра')).toHaveAttribute('aria-pressed', 'true')
    await expect(button(picker, 'Завтра в полночь')).toHaveAttribute('aria-pressed', 'true')
    await expect(button(picker, 'В 18:00')).toHaveAttribute('aria-pressed', 'false')

    const relative = button(picker, 'Напоминание через два часа')
    await expect(relative).toHaveAccessibleDescription(/\d{2}:\d{2}/)
    const preview = await relative.getAttribute('aria-describedby')
    await expect(picker.locator('[id="' + preview + '"]')).toBeVisible()
    await relative.focus()
    await relative.press('Enter')
    await expect(relative).toHaveAttribute('aria-pressed', 'true')
    await expect(picker.locator('.wheel-switch button').last()).toHaveText((await picker.locator('[id="' + preview + '"]').innerText()).slice(-5))
})

test('calendar shortcuts preserve time, explicit midnight replaces it, and dismissal keeps the confirmed value', async ({ page }) => {
    const renderedDay = await moscowRenderDate(page)
    const tomorrow = new Date(Date.parse(renderedDay) + 86400000).toISOString().slice(0, 10)
    const picker = field(page, 'separate')
    const editor = input(page, 'separate')
    await type(page, 'separate', '200120271845')
    await button(picker, 'Открыть календарь').click()
    await button(picker, 'Завтра').click()
    await button(picker, 'Готово').click()
    await expect(editor).toHaveValue(dateLabel(tomorrow) + ' 18:45')

    for (const dismiss of [
        () => button(picker, 'Отмена').click(),
        () => picker.getByRole('spinbutton', { name: 'Часы' }).press('Escape'),
        () => input(page, 'favorite').click(),
    ]) {
        await button(picker, 'Открыть календарь').click()
        await button(picker, 'Завтра в полночь').click()
        await expect(picker.locator('[data-center]')).toHaveText(['00', '00'])
        await dismiss()
        await expect(picker.getByRole('dialog')).toBeHidden()
        await expect(editor).toHaveValue(dateLabel(tomorrow) + ' 18:45')
    }

    await button(picker, 'Открыть календарь').click()
    await button(picker, 'Завтра в полночь').click()
    await button(picker, 'Готово').click()
    await expect(editor).toHaveValue(dateLabel(tomorrow) + ' 00:00')
})

test('keyboard respects the minute step across zero and Escape discards the draft', async ({ page }) => {
    await type(page, 'quarter', '1200')
    const editor = input(page, 'quarter')
    await editor.focus()
    await editor.press('ArrowRight')
    await editor.press('ArrowDown')
    await expect(editor).toHaveValue('12:45')
    const picker = field(page, 'quarter')
    await button(picker, 'Выбрать время').click()
    const minutes = picker.getByRole('spinbutton', { name: 'Минуты' })
    await expect(picker.getByRole('spinbutton', { name: 'Часы' })).toBeFocused()
    await minutes.press('ArrowDown')
    await expect(minutes).toHaveAttribute('aria-valuenow', '0')
    await minutes.press('Escape')
    await expect(editor).toHaveValue('12:45')
})

test('dragging a column changes it independently and only Done commits the time', async ({ page }) => {
    await type(page, 'precise', '235959')
    const picker = field(page, 'precise')
    await button(picker, 'Выбрать время').click()
    await expect(picker.getByRole('spinbutton', { name: 'Часы' })).toBeFocused()
    for (const column of ['Часы', 'Минуты', 'Секунды']) {
        const track = picker.getByRole('spinbutton', { name: column })
        await expect(track).toHaveAttribute('aria-valuenow', column === 'Часы' ? '23' : '59')
        const { x, y, width, height } = await track.boundingBox()
        await page.mouse.move(x + width / 2, y + height * 0.6)
        await page.mouse.down()
        await page.mouse.move(x + width / 2, y + height * 0.4, { steps: 6 })
        await page.mouse.up()
        await expect(track).toHaveAttribute('aria-valuenow', '0')
    }
    await expect(input(page, 'precise')).toHaveValue('23:59:59')
    await button(picker, 'Готово').click()
    await expect(input(page, 'precise')).toHaveValue('00:00:00')
})

test.describe('touch', () => {
    test.use({ isMobile: true, hasTouch: true, viewport: { width: 360, height: 740 } })

    test('a narrow touch picker shows previews and applies them with a tap', async ({ page }) => {
        const picker = field(page, 'separate')
        await button(picker, 'Открыть календарь').tap()
        const tomorrow = button(picker, 'Завтра')
        const evening = button(picker, 'В 18:00')
        const previewId = await evening.getAttribute('aria-describedby')
        await expect(picker.locator('[id="' + previewId + '"]')).toBeVisible()
        expect((await tomorrow.boundingBox()).x).toBe((await evening.boundingBox()).x)
        await tomorrow.tap()
        await evening.tap()
        await expect(tomorrow).toHaveAttribute('aria-pressed', 'true')
        await expect(evening).toHaveAttribute('aria-pressed', 'true')
    })

    test('native swipe scrolls minutes and keeps hours and seconds unchanged', async ({ page }) => {
        const picker = field(page, 'precise')
        await button(picker, 'Выбрать время').tap()
        await button(picker, '12:30:45').tap()
        const minutes = picker.getByRole('spinbutton', { name: 'Минуты' })
        await expect(minutes).toHaveAttribute('aria-valuenow', '30')
        const box = await minutes.boundingBox()
        const client = await page.context().newCDPSession(page)
        const touch = (type, fraction) => client.send('Input.dispatchTouchEvent', {
            type,
            touchPoints: fraction ? [{ x: box.x + box.width / 2, y: box.y + box.height * fraction }] : [],
        })
        await touch('touchStart', 0.8)
        for (let i = 1; i <= 10; i++) await touch('touchMove', 0.8 - i * 0.05)
        await touch('touchEnd')
        await expect(minutes).not.toHaveAttribute('aria-valuenow', '30')
        await button(picker, 'Готово').tap()
        await expect(input(page, 'precise')).toHaveValue(/^12:(?!30)\d\d:45$/)
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(360)
    })
})

test('first click on a populated month edits only the month', async ({ page }) => {
    await type(page, 'favorite', '15012027')
    const editor = input(page, 'favorite')
    const position = await editor.evaluate(el => {
        const style = getComputedStyle(el)
        const context = document.createElement('canvas').getContext('2d')
        context.font = [style.fontWeight, style.fontSize, style.fontFamily].join(' ')
        return { x: parseFloat(style.paddingLeft) + context.measureText('15.0').width, y: el.clientHeight / 2 }
    })
    await editor.click({ position })
    await editor.pressSequentially('02')
    await editor.press('Tab')
    await expect(editor).toHaveValue('15.02.2027')
})

test('a time shortcut moves the visible wheels even before selecting a day', async ({ page }) => {
    await page.clock.setFixedTime(new Date('2027-01-15T08:15:00Z'))
    const picker = field(page, 'separate')
    await button(picker, 'Открыть календарь').click()
    await button(picker, 'Время').click()
    const minutes = picker.getByRole('spinbutton', { name: 'Минуты' })
    await expect(minutes).toHaveAttribute('aria-valuenow', '15')
    await expect(picker.locator('[data-center]')).toHaveText(['11', '15'])
    await button(picker, 'В 18:00').click()
    await expect(picker.locator('[data-center]')).toHaveText(['18', '00'])
    await expect(button(picker, 'Готово')).toBeDisabled()
})

test('leaving a partially typed year never guesses the century', async ({ page }) => {
    await type(page, 'favorite', '150120')
    const editor = input(page, 'favorite')
    await expect(editor).toHaveValue('15.01.20ГГ')
    await expect(editor).toHaveJSProperty('validationMessage', 'Заполните поле полностью.')
})

test('mouse wheel only changes the draft and outside click cancels it', async ({ page }) => {
    await type(page, 'plain', '1430')
    const picker = field(page, 'plain')
    await button(picker, 'Выбрать время').click()
    await expect(picker.getByRole('spinbutton', { name: 'Часы' })).toBeFocused()
    const minutes = picker.getByRole('spinbutton', { name: 'Минуты' })
    await minutes.hover()
    await page.mouse.wheel(0, 80)
    await expect(minutes).not.toHaveAttribute('aria-valuenow', '30')
    await page.locator('h1').click()
    await expect(picker.getByRole('dialog')).toBeHidden()
    await expect(input(page, 'plain')).toHaveValue('14:30')
})

for (const outcome of ['apply', 'Escape', 'outside click']) {
    test(`delayed live date shortcut in a table action modal — ${outcome}`, async ({ page }) => {
        await page.setExtraHTTPHeaders({ 'X-Workbench-Shortcut-Clock': 'midnight' })
        await page.goto('/shortcut-table')
        await page.getByText('Назначить дату', { exact: true }).click()
        const picker = field(page, 'our_date')
        const trigger = button(picker, 'Открыть календарь')
        const tomorrow = button(picker, 'Завтра')
        const network = await controlShortcutResponses(page)
        await trigger.click()
        await (await network.next()).respond()
        await tomorrow.click()
        const click = await network.next()
        await click.fetch()
        // Allow the browser to dispatch focusout before the response reaches Livewire.
        await page.waitForTimeout(300)
        await expect(trigger).toHaveAttribute('aria-expanded', 'true')
        await expect(tomorrow).toBeFocused()
        if (outcome === 'Escape') await page.keyboard.press('Escape')
        if (outcome === 'outside click') await page.locator('.fi-modal-heading').click()
        if (outcome !== 'apply') await expect(trigger).toHaveAttribute('aria-expanded', 'false')

        await click.respond()
        await page.evaluate(() => new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve))))
        await expect(trigger).toHaveAttribute('aria-expanded', 'false')
        await expect(input(page, 'our_date')).toHaveValue(outcome === 'apply' ? '17.01.2027' : '')
        await expect.poll(() => picker.evaluate(el => {
            const component = window.Livewire.find(el.closest('[wire\\:id]').getAttribute('wire:id'))
            return component.mountedActions[0].data.our_date
        })).toBe(outcome === 'apply' ? '2027-01-17' : null)
    })
}
