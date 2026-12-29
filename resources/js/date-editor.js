// Register the combined field before Alpine initialises the nested x-load directive.
// The two modules are fetched only if a date with time is actually rendered.
let calendarRegistered = false

// Keep drafts as civil fields. Only Filament converts a complete timestamp to storage time.
export default function dateEditor({
    format, zone, steps, calendarSrc, wheelSrc, showDaysOutsideCurrentMonth, fixedWeekNumber, min, max, disabledDates, closeOnDateSelection,
}, value, shortcuts) {
    if (calendarSrc && !calendarRegistered) {
        window.Alpine.asyncData('filamentWheelCalendar', async () => {
            const [{ default: wheels }, { default: calendar }] = await Promise.all([import(wheelSrc), import(calendarSrc)])
            return (steps, zone, options) => wheels(steps, zone, calendar(options), options.locale)
        })
        calendarRegistered = true
    }

    const mask = { d: 'ДД', m: 'ММ', Y: 'ГГГГ', H: 'ЧЧ', i: 'ММ', s: 'СС' }
    const parts = []
    let offset = 0
    const placeholder = [...format].map(token => {
        const text = mask[token] ?? token
        if (mask[token]) parts.push({ token, start: offset, end: offset + text.length })
        offset += text.length
        return text
    }).join('')
    const date = format.includes('Y')
    const time = format.includes('H')
    const seconds = format.includes('s')
    const storage = [date && 'Y-m-d', time && (seconds ? 'H:i:s' : 'H:i')].filter(Boolean).join(' ')
    const clock = new Intl.DateTimeFormat('sv-SE', {
        timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
    })
    const localTimestamp = date && time && new Intl.DateTimeFormat('sv-SE', {
        timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
    })
    const pad = n => String(n).padStart(2, '0')
    const draft = {}

    function isNonexistentTime(day, at) {
        const stamp = day + ' ' + (at.length === 5 ? at + ':00' : at)
        const asUtc = value => Date.parse(value.replace(' ', 'T') + 'Z')
        const formatLocal = instant => localTimestamp.format(instant).padStart(19, '0')
        const wallTime = asUtc(stamp)
        const dayMs = 86_400_000

        // Try the offsets on either side of a transition. A gap has no matching instant.
        return ![wallTime - dayMs, wallTime + dayMs].some(sample => {
            const offset = asUtc(formatLocal(sample)) - sample
            return Number.isFinite(offset) && formatLocal(wallTime - offset) === stamp
        })
    }

    function fill(pattern, values) {
        for (const token of pattern) {
            if (mask[token]) draft[token] = values.shift() ?? ''
        }
    }

    return {
        value,
        selectedDay: null,
        monthCursor: null,
        yearCursor: null,
        firstYear: 1,
        index: 0,
        buffer: '',
        shortcuts,
        shortcutLimits: { min, max, disabledDates, steps },
        shortcutRequestVersion: 0,
        shortcutPending: false,
        shortcutRetry: false,

        init() {
            this.read(this.value)
            this.$watch('value', next => {
                if (next !== this.serialize()) this.read(next)
            })
        },

        today() {
            return clock.format(new Date())
        },

        shortcutMatches({ date: shortcutDate, time: shortcutTime }) {
            return (shortcutDate === undefined || shortcutDate === this.selectedDay)
                && (shortcutTime === undefined || (this.timeChosen && shortcutTime === this.timeLabel))
        },

        shortcutDay(day) {
            const parsed = window.dayjs.utc(day + 'T00:00:00Z')
            return this.focusedDate ? parsed.locale(this.focusedDate.locale()) : parsed
        },

        selectionDisabled({ date: day = this.state, time: at = this.timeChosen ? this.timeLabel : null }, checkSteps = false) {
            const { min, max, disabledDates, steps: currentSteps = steps } = this.shortcutLimits
            if (date && day) {
                if (!/^\d{4}-\d{2}-\d{2}$/.test(day) || day.startsWith('0000-')
                    || this.shortcutDay(day).format('YYYY-MM-DD') !== day || disabledDates.includes(day)
                    || (min && day < min.slice(0, 10)) || (max && day > max.slice(0, 10))) return true
            }

            if (!time || !at) return false
            if (checkSteps) {
                const [hour, minute, second = 0] = at.split(':').map(Number)
                if (hour % currentSteps.H || minute % currentSteps.i || (seconds && second % currentSteps.s)) return true
            }
            if (date && !day) return false
            if (day && isNonexistentTime(day, at)) return true

            const stamp = (day ? day + ' ' : '') + (at.length === 5 ? at + ':00' : at)
            const limit = bound => date ? bound : bound.slice(-8)
            return !!((min && stamp < limit(min)) || (max && stamp > limit(max)))
        },

        shortcutDisabled(shortcut, invalidLocalTime = false) {
            return invalidLocalTime || this.selectionDisabled(shortcut, true)
        },

        shortcutDraft() {
            return { date: this.state ?? null, time: this.timeChosen ? this.timeLabel : null }
        },

        shortcutDraftChanged() {
            if (this.isPanelOpen) {
                this.requestShortcuts()
            } else {
                this.shortcutRequestVersion++
                this.shortcutPending = this.shortcutRetry = false
            }
        },

        chooseShortcut(shortcut) {
            if (!this.shortcutPending && shortcut.id && !this.shortcutDisabled(shortcut.parts, shortcut.invalidLocalTime)) {
                this.requestShortcuts(shortcut.id)
            }
        },

        async requestShortcuts(id = null) {
            if (!this.isPanelOpen) return

            const version = ++this.shortcutRequestVersion
            const draft = this.shortcutDraft()
            const isCurrent = () => {
                const current = this.shortcutDraft()
                return this.$root.isConnected && this.isPanelOpen && version === this.shortcutRequestVersion
                    && current.date === draft.date && current.time === draft.time
            }
            this.shortcutPending = true
            this.shortcutRetry = false

            const args = { id, draft }
            // Discard stale Livewire snapshots before they can sync the confirmed field value.
            const stopIntercepting = this.$wire.$interceptMessage('callSchemaComponentMethod', ({ message, onSuccess, onError }) => {
                if (!message.getActions().some(action => action.params[2] === args)) return

                onSuccess(() => { if (!isCurrent()) message.cancel() })
                onError(({ response, preventDefault }) => { if (response.status !== 419) preventDefault() })
            })

            try {
                const result = await this.$callSchemaComponentMethod('resolveLiveShortcuts', args, { async: true, renderless: true })
                if (!isCurrent()) return
                if (!result) {
                    this.shortcutRetry = id
                    return
                }

                this.shortcuts = result.shortcuts
                if (result.limits) this.shortcutLimits = result.limits
                if (result.applied) this.applyShortcut(result.applied.parts, result.applied.invalidLocalTime)
            } catch {
                if (isCurrent()) this.shortcutRetry = id
            } finally {
                stopIntercepting()
                if (version === this.shortcutRequestVersion) this.shortcutPending = false
            }
        },

        applyShortcut(shortcut, invalidLocalTime) {
            if (this.shortcutDisabled(shortcut, invalidLocalTime)) return

            this.monthCursor = this.yearCursor = null
            this.focusedDate = this.shortcutDay(shortcut.date)
            this.pick(shortcut.date)
            if (closeOnDateSelection) this.closePanel(true)
        },

        calendarWeeks(weeks, focused) {
            if (!weeks.length || !focused) return []

            // Filament determines the week boundaries. Day.js resolves day 0 and
            // overflow days in the same civil calendar, including across New Year.
            const offset = weeks[0].indexOf(1)
            const count = Math.max(weeks.length, fixedWeekNumber ?? 0)
            const today = this.today()
            return Array.from({ length: count }, (_, row) =>
                Array.from({ length: 7 }, (_, column) => {
                    const outside = !weeks[row]?.[column]
                    if (outside && !showDaysOutsideCurrentMonth) return null

                    const date = focused.date(row * 7 + column - offset + 1)
                    if (date.year() < 1 || date.year() > 9999) return null
                    const iso = date.format('YYYY-MM-DD')
                    return {
                        date, iso, outside, number: date.date(),
                        label: date.format('dddd, D MMMM YYYY'),
                        today: iso === today,
                        selected: iso === this.selectedDay,
                        disabled: this.dateIsDisabled(date),
                        focused: !outside && date.date() === focused.date(),
                    }
                })
            )
        },

        // Keep navigation separate from the day committed to the input.
        focusMonth(month) {
            if (month.year() < 1 || month.year() > 9999) return
            this.monthCursor = month
            this.$nextTick(() => this.$refs.months.querySelector('[tabindex="0"]')?.focus({ preventScroll: true }))
        },

        chooseMonth(index, day) {
            // Clamp the day only after both the year and month are known.
            const target = this.monthCursor.month(index)
            this.monthCursor = null
            return target.date(Math.min(day, target.daysInMonth()))
        },

        focusYear(year) {
            const clamp = (n, max) => Math.min(max, Math.max(1, n))
            if (this.yearCursor === null) {
                this.firstYear = clamp(year - 4, 9988)
            } else if (year < this.firstYear || year > this.firstYear + 11) {
                this.firstYear = clamp(this.firstYear + (year < this.firstYear ? -12 : 12), 9988)
            }
            this.yearCursor = clamp(year, 9999)
            this.$nextTick(() => this.$refs.years.querySelector('[tabindex="0"]')?.focus({ preventScroll: true }))
        },

        cancelYear() {
            this.yearCursor = null
            this.$nextTick(() => (this.monthCursor ? this.$refs.monthYear : this.$refs.chooseYear).focus())
        },

        read(raw) {
            fill(storage, raw?.split(/[- :]/).map(part => part === '_' ? '' : part) ?? [])
            this.paint()
        },

        serialize() {
            if (!Object.values(draft).some(Boolean)) return null
            return [...storage].map(t => mask[t] ? draft[t] || '_' : t).join('')
        },

        paint() {
            const { Y, m, d } = draft
            const day = [Y, m, d].join('-')
            const validDay = /^\d{4}-\d{2}-\d{2}$/.test(day) && +Y > 0 && +m >= 1 && +m <= 12
                && +d >= 1 && +d <= new Date(Date.UTC(+Y, +m, 0)).getUTCDate()
            this.selectedDay = validDay ? day : null
            const input = this.$refs.editor
            const state = this.serialize()
            input.value = state === null && document.activeElement !== input ? '' : [...format].map(t =>
                mask[t] ? draft[t] + mask[t].slice(draft[t].length) : t
            ).join('')
            const incomplete = parts.some(({token}) => draft[token].length !== mask[token].length)
            const badTime = time && (+draft.H > 23 || +draft.i > 59 || (seconds && +draft.s > 59))
            input.setCustomValidity(state === null ? '' : incomplete ? 'Заполните поле полностью.'
                : date && !validDay ? 'Такой даты нет. Проверьте день, месяц и год.'
                : badTime ? 'Проверьте время.'
                : date && time && isNonexistentTime(day, state.slice(11)) ? 'Такого местного времени нет. Выберите другое время.' : '')
        },

        update() {
            this.paint()
            this.value = this.serialize()
        },

        select(index) {
            this.index = Math.min(parts.length - 1, Math.max(0, index))
            const part = parts[this.index]
            this.$refs.editor.setSelectionRange(part.start, part.end)
        },

        focus() {
            // Let the browser place the caret on pointer focus. The click selects that segment.
            if (this.value && this.$refs.editor.matches(':active')) return
            this.paint()
            this.select(0)
        },

        place() {
            const input = this.$refs.editor
            if (input.selectionEnd > input.selectionStart) return
            this.buffer = ''
            this.select(this.value ? parts.findIndex(p => input.selectionStart <= p.end) : 0)
        },

        clear() {
            this.buffer = ''
            fill(storage, [])
            this.update()
            this.$refs.editor.focus()
            this.select(0)
        },

        pick(day) {
            fill('Ymd', day.split('-'))
            this.update()
        },

        replace(text) {
            text = text.trim()
            if (!text) return this.clear()
            const values = text.match(/\d+/g) ?? []
            if (/^\d+$/.test(text)) {
                const expected = parts.reduce((sum, p) => sum + mask[p.token].length, 0)
                if (text.length !== expected) return this.invalidPaste()
                let position = 0
                for (const {token} of parts) {
                    const length = mask[token].length
                    draft[token] = text.slice(position, position + length)
                    position += length
                }
            } else {
                if (!/^[\d./: -]+$/.test(text) || values.length !== parts.length) return this.invalidPaste()
                const pattern = date && /^\d{4}-/.test(text) ? storage : format
                const tokens = [...pattern].filter(t => mask[t])
                if (tokens.some((t, i) => values[i].length > mask[t].length)) return this.invalidPaste()
                fill(pattern, values.map(pad))
            }
            this.finish()
            this.select(parts.length - 1)
        },

        invalidPaste() {
            this.paint()
            const input = this.$refs.editor
            input.setCustomValidity('Введите значение в формате ' + placeholder)
            input.reportValidity()
        },

        finish() {
            this.buffer = ''
            this.update()
        },

        beforeInput(event) {
            if (!event.cancelable) return
            event.preventDefault()
            if (event.inputType.startsWith('delete')) this.erase(event.inputType.endsWith('Backward'))
            else if (/^\d$/.test(event.data)) this.digit(event.data)
            else if (event.data) this.replace(event.data)
        },

        allSelected() {
            const el = this.$refs.editor
            return el.selectionStart === 0 && el.selectionEnd === placeholder.length
        },

        digit(char) {
            if (this.allSelected()) this.clear()
            const { token } = parts[this.index]
            this.buffer += char
            draft[token] = this.buffer
            const complete = this.buffer.length === mask[token].length
            if (complete) this.buffer = ''
            this.update()
            this.select(this.index + Number(complete))
        },

        erase(backwards) {
            if (this.allSelected()) return this.clear()
            this.buffer = ''
            if (backwards && !draft[parts[this.index].token]) this.select(this.index - 1)
            draft[parts[this.index].token] = ''
            this.update()
            this.select(this.index)
        },

        key(event) {
            if (event.ctrlKey || event.metaKey || event.altKey) return
            const key = event.key
            if (key === 'Enter' || key === 'Tab') {
                this.finish()
                return
            }
            if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Backspace', 'Delete', '.', '/', ':', ' '].includes(key)) return
            event.preventDefault()
            if (key === 'Delete' || key === 'Backspace') return this.erase(key === 'Backspace')
            const {token} = parts[this.index]
            const typed = this.buffer
            this.buffer = ''
            if (key === 'ArrowUp' || key === 'ArrowDown') {
                const [y, m, d] = this.today().split('-')
                const start = { Y: y, m, d, H: 0, i: 0, s: 0 }
                const min = 'Ymd'.includes(token) ? 1 : 0
                const max = { Y: 9999, m: 12, d: 31, H: 23, i: 59, s: 59 }[token]
                const step = steps[token] ?? 1
                const current = Number(draft[token] || start[token])
                const next = key === 'ArrowUp'
                    ? (Math.floor(current / step) + 1) * step
                    : (Math.ceil(current / step) - 1) * step
                const last = Math.floor(max / step) * step
                draft[token] = String(next > max ? min : next < min ? last : next).padStart(mask[token].length, '0')
                this.update()
                this.select(this.index)
                return
            }
            if (key !== 'ArrowLeft' && key !== 'ArrowRight') {
                if (!typed) return
                if (token !== 'Y') draft[token] = pad(draft[token])
                this.update()
            }
            this.select(this.index + (key === 'ArrowLeft' ? -1 : 1))
        },
    }
}
