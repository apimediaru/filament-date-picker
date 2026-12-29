export default function timeWheels(steps, zone, calendar = null, locale = null) {
    const tokens = Object.keys(steps)
    const limit = token => token === 'H' ? 24 : 60
    const pad = n => String(n).padStart(2, '0')
    const clock = new Intl.DateTimeFormat('en-GB', {
        timeZone: zone, hourCycle: 'h23', hour: '2-digit', minute: '2-digit', second: '2-digit',
    })
    const rows = new Map()

    function now() {
        const parts = clock.format(new Date()).split(':')
        return Object.fromEntries(tokens.map((token, i) => [token, +parts[i] - parts[i] % steps[token]]))
    }

    // Repeat the sequence around the middle, then re-centre only after native scrolling stops.
    function build(track, value) {
        const token = track.dataset.token
        const options = []
        for (let n = 0; n < limit(token); n += steps[token]) options.push(n)
        if (!options.includes(value)) {
            // Keep a manually entered time intact even when the picker offers larger steps.
            options.push(value)
            options.sort((a, b) => a - b)
        }
        const middle = Math.ceil(60 / options.length) * options.length
        const list = document.createDocumentFragment()
        for (let i = 0; i < middle * 2 + options.length; i++) {
            const row = document.createElement('div')
            row.setAttribute('aria-hidden', 'true')
            row.textContent = pad(options[i % options.length])
            list.append(row)
        }
        track.removeAttribute('data-dragging')
        track.replaceChildren(list)
        const height = track.firstElementChild.getBoundingClientRect().height
        rows.set(track, { options, middle, height })
        position(track, middle + options.indexOf(value))
    }

    function highlight(track, index) {
        const row = rows.get(track)
        if (row.index === index) return
        if (row.index !== undefined) {
            track.children[row.index].removeAttribute('data-center')
            track.children[row.index - 1].removeAttribute('data-near')
            track.children[row.index + 1].removeAttribute('data-near')
        }
        row.index = index
        track.children[index].setAttribute('data-center', '')
        track.children[index - 1].setAttribute('data-near', '')
        track.children[index + 1].setAttribute('data-near', '')
    }

    function position(track, index) {
        track.scrollTop = (index - 2) * rows.get(track).height
        highlight(track, index)
    }

    return {
        ...calendar,
        state: null,
        isPanelOpen: false,
        onTime: false,
        digits: {},
        timeChosen: false,
        bufferedDigit: '',
        get selectedDay() { return this.state },
        get dayLabel() {
            return this.state ? this.getSelectedDate().format('D MMM YYYY') : 'Дата'
        },
        get timeLabel() { return tokens.map(t => pad(this.digits[t])).join(':') },
        get canApply() { return this.timeChosen && (!calendar || !!this.state) && !this.selectionDisabled({ time: this.timeLabel }) },
        getToday() { return window.dayjs.utc(this.today()).locale(locale) },
        begin() {
            const raw = this.value ?? ''
            const parts = raw.split(' ')
            this.state = calendar && /^\d{4}-\d{2}-\d{2}$/.test(parts[0]) && this.shortcutDay(parts[0]).format('YYYY-MM-DD') === parts[0]
                ? parts[0] : null
            const time = (parts[calendar ? 1 : 0] ?? '').split(':')
            this.digits = now()
            this.timeChosen = true
            tokens.forEach((token, i) => {
                if (/^\d\d$/.test(time[i]) && +time[i] < limit(token)) this.digits[token] = +time[i]
                else this.timeChosen = false
            })
            this.isPanelOpen = true
            if (calendar) {
                this.focusedDate = this.getSelectedDate() ?? this.getDefaultFocusedDate() ?? this.getToday()
                this.setupDaysGrid()
                this.showDate()
            } else this.showTime(this.timeChosen)
        },
        showDate() {
            this.onTime = false
            this.yearCursor = this.monthCursor = null
            this.isPanelReady = true
            this.focusCalendarDate()
            this.fit()
        },
        showTime(timeChosen = true) {
            // Ignore scroll events from the previous draft while the tracks reopen.
            rows.clear()
            this.onTime = true
            this.timeChosen = timeChosen
            this.bufferedDigit = ''
            this.$nextTick(() => {
                if (!this.isPanelOpen || !this.onTime) return
                const tracks = this.$refs.panel.querySelectorAll('.wheel-track')
                tracks.forEach(track => build(track, this.digits[track.dataset.token]))
                tracks[0].focus({ preventScroll: true })
                this.fit()
            })
        },
        fit() {
            this.$nextTick(() => {
                if (!this.isPanelOpen) return
                const panel = this.$refs.panel
                const field = panel.closest('.fi-date-editor')
                const room = () => {
                    const { top, bottom } = field.getBoundingClientRect()
                    return Math.max(top, innerHeight - bottom) - 16
                }
                const rect = field.getBoundingClientRect()
                if (rect.top < 0 || rect.bottom > innerHeight || panel.scrollHeight > room()) {
                    field.scrollIntoView({ block: rect.top > innerHeight / 2 ? 'end' : 'start', behavior: 'instant' })
                }
                panel.style.maxHeight = Math.max(140, room()) + 'px'
                panel.scrollTop = 0
            })
        },
        setState(day) {
            if (!day) return
            this.state = day.format('YYYY-MM-DD')
            this.showTime()
        },
        applyShortcut(shortcut, invalidLocalTime) {
            if (this.shortcutDisabled(shortcut, invalidLocalTime)) return
            if (shortcut.date) {
                this.focusedDate = this.shortcutDay(shortcut.date)
                this.state = shortcut.date
            }
            if (shortcut.time) {
                const time = shortcut.time.split(':')
                tokens.forEach((token, i) => this.digits[token] = +time[i])
                this.timeChosen = true
            }
            this.yearCursor = this.monthCursor = null
            if (!calendar || this.state || this.onTime) this.showTime(this.timeChosen)
        },
        useNow() {
            this.digits = now()
            this.showTime()
        },
        dismiss(restore = false) {
            if (!this.isPanelOpen) return
            this.isPanelOpen = false
            if (restore) this.$refs.button.focus({ preventScroll: true })
        },
        accept() {
            if (!this.canApply) return
            // This is the only write to the outer editor and Livewire.
            this.value = (calendar ? this.state + ' ' : '') + this.timeLabel
            this.dismiss(true)
        },
        startDrag(event) {
            const track = event.currentTarget
            const row = rows.get(track)
            if (!row) return
            row.dragged = false
            // Touch keeps the browser's own panning and momentum.
            if (event.pointerType !== 'mouse' || event.button !== 0) return
            this.bufferedDigit = ''
            row.drag = { id: event.pointerId, y: event.clientY, top: track.scrollTop }
            event.target.setPointerCapture(event.pointerId)
        },
        moveDrag(event) {
            const track = event.currentTarget
            const row = rows.get(track)
            if (row?.drag?.id !== event.pointerId) return
            const delta = row.drag.y - event.clientY
            if (!row.dragged) {
                if (Math.abs(delta) < 4) return
                row.dragged = true
                track.setAttribute('data-dragging', '')
            }
            track.scrollTop = row.drag.top + delta
        },
        endDrag(event) {
            const track = event.currentTarget
            const row = rows.get(track)
            if (row?.drag?.id !== event.pointerId) return
            row.drag = null
            if (!row.dragged) return
            this.settleWheel(track)
            track.removeAttribute('data-dragging')
        },
        scrollWheel(track) {
            const row = rows.get(track)
            if (!row || !track.clientHeight || !this.onTime || !this.isPanelOpen) return
            const index = Math.max(2, Math.min(track.children.length - 3, Math.round(track.scrollTop / row.height) + 2))
            if (index !== row.index) this.timeChosen = true
            highlight(track, index)
            this.digits[track.dataset.token] = row.options[index % row.options.length]
        },
        settleWheel(track) {
            const row = rows.get(track)
            if (!row || row.drag || !track.clientHeight || !this.onTime || !this.isPanelOpen) return
            this.scrollWheel(track)
            const center = row.middle + row.index % row.options.length
            if (track.scrollTop !== (center - 2) * row.height) position(track, center)
        },
        pickRow(event) {
            const track = event.currentTarget
            if (track === event.target) return
            const row = rows.get(track)
            if (!row || row.dragged) return
            const index = row.options.indexOf(+event.target.textContent)
            this.bufferedDigit = ''
            track.focus({ preventScroll: true })
            this.digits[track.dataset.token] = row.options[index]
            this.timeChosen = true
            position(track, row.middle + index)
        },
        wheelKey(event) {
            if (event.ctrlKey || event.metaKey || event.altKey) return
            const track = event.currentTarget
            const token = track.dataset.token
            const row = rows.get(track)
            if (!row) return
            const list = row.options
            const tracks = this.$refs.panel.querySelectorAll('.wheel-track')
            const move = by => tracks[tokens.indexOf(token) + by]?.focus({ preventScroll: true })
            let index = list.indexOf(this.digits[token])
            let advance = false
            const previous = this.bufferedDigit
            this.bufferedDigit = ''
            if (/^\d$/.test(event.key)) {
                const text = previous + event.key
                if (text.length === 1 && +text * 10 < limit(token)) this.bufferedDigit = text
                else advance = true
                index = list.indexOf(+text)
                if (index < 0) return
            } else {
                switch (event.key) {
                    case 'ArrowLeft': event.preventDefault(); return move(-1)
                    case 'ArrowRight': event.preventDefault(); return move(1)
                    case 'ArrowUp': index--; break
                    case 'ArrowDown': index++; break
                    case 'Home': index = 0; break
                    case 'End': index = list.length - 1; break
                    default: return
                }
            }
            event.preventDefault()
            index = (index + list.length) % list.length
            this.digits[token] = list[index]
            this.timeChosen = true
            position(track, row.middle + index)
            if (advance) move(1)
        },
    }
}
