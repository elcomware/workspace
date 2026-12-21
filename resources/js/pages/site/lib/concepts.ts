export {};
const buttons = document.querySelectorAll<HTMLButtonElement>('[data-goal]');
buttons.forEach((button) =>
    button.addEventListener('click', () => {
        buttons.forEach((item) =>
            item.setAttribute('aria-pressed', String(button === item)),
        );
        document.querySelector('.answer')!.textContent = button.dataset.copy!;
        const link = document.querySelector<HTMLAnchorElement>('#needs-link')!;
        link.search = '?goal=' + button.dataset.goal;
        history.replaceState(
            history.state,
            '',
            location.pathname + link.search,
        );
        link.querySelector('span')!.textContent = button.dataset.action!;
    }),
);
const initialGoal = new URLSearchParams(location.search).get('goal');
if (initialGoal === 'upgrade')
    document.querySelector<HTMLButtonElement>('[data-goal="upgrade"]')?.click();

const hero = document.querySelector('.hero');
if (hero) {
    const screens = [...hero.querySelectorAll<HTMLElement>('[data-slide]')];
    const photos = hero.querySelectorAll('.backdrop');
    let active = 0;
    function display(target: number) {
        active = (target + screens.length) % screens.length;
        const data = screens[active].dataset;
        photos.forEach((photo, i) =>
            photo.classList.toggle('visible-slide', i === active),
        );
        screens.forEach((btn, i) =>
            btn.setAttribute('aria-current', String(i === active)),
        );
        hero!
            .querySelectorAll<HTMLElement>('[data-field]')
            .forEach((node) => (node.textContent = data[node.dataset.field!]!));
        hero!.querySelector('[data-more]')!.setAttribute('href', data.href!);
        hero!
            .querySelector('[data-brief]')!
            .setAttribute('href', data.contact!);
        hero!.querySelector('[data-index]')!.textContent = String(
            active + 1,
        ).padStart(2, '0');
    }
    screens.forEach((btn, i) =>
        btn.addEventListener('click', () => display(i)),
    );
    hero.querySelectorAll<HTMLElement>('[data-step]').forEach((btn) =>
        btn.addEventListener('click', () =>
            display(active + Number(btn.dataset.step)),
        ),
    );
}
