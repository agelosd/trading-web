import { describe, expect, test } from 'vite-plus/test';
import { noticesFrom } from '@/lib/transfers';
import type { MoneyAlerts, Transfer } from '@/types/money';

function transfer(changed: Partial<Transfer> = {}): Transfer {
    return {
        from: 'Kraken',
        to: 'Backpack EU',
        amount: 8_400,
        reason: 'little free',
        free: 10_900,
        sent_at: '2027-01-11T12:00:00Z',
        arrives_at: '2027-01-23T12:00:00Z',
        needed: true,
        ...changed,
    };
}

function money(transfers: Transfer[], nothingFree: string[] = []): MoneyAlerts {
    return { least_free: 12_000, transfers, nothing_free: nothingFree };
}

// The amounts are written as this computer writes them, so only their digits are compared.
function words(text: string): string {
    return text.replace(
        /€\s?(\d+)[.,\s](\d{3})|(\d+)[.,\s](\d{3})\s?€/g,
        (_, a, b, c, d) => `EUR ${a ?? c},${b ?? d}`,
    );
}

function shown(alerts: MoneyAlerts) {
    return noticesFrom(alerts).map(({ kind, title, lines, text }) => ({
        kind,
        title: words(title),
        lines: lines.map(words),
        text: words(text),
    }));
}

const REAL =
    'With real money you would have to do this now. This is play money, so the engine has already done it.';
const UNTIL = 'Until it arrives, new purchases go to the next cheapest broker.';

describe('money that has to be transferred', () => {
    test('nothing has to be done', () => {
        expect(noticesFrom(money([]))).toEqual([]);
    });

    test('it is needed now', () => {
        expect(shown(money([transfer()]))).toEqual([
            {
                kind: 'needed',
                title: 'Please transfer EUR 8,400 from Kraken to Backpack EU',
                lines: [],
                text: `Only EUR 10,900 is free at Backpack EU, and it should be at least EUR 12,000. ${UNTIL} ${REAL}`,
            },
        ]);
    });

    test('it is on its way', () => {
        expect(shown(money([transfer({ needed: false })]))).toEqual([
            {
                kind: 'on its way',
                title: 'EUR 8,400 is on its way from Kraken to Backpack EU',
                lines: [],
                text: 'Since 11 January, and it should be there by 23 January.',
            },
        ]);
    });

    test.each([
        {
            reason: 'little free' as const,
            free: -1_900,
            text: `Nothing is free at Backpack EU, and it should be at least EUR 12,000. ${UNTIL} ${REAL}`,
        },
        {
            reason: 'order refused' as const,
            free: 12_050,
            text: `Only EUR 12,050 is free at Backpack EU. That was too little for an order, because EUR 12,000 must stay free. ${UNTIL} ${REAL}`,
        },
        {
            reason: 'new broker' as const,
            free: 0,
            text: `Backpack EU is new on the list and has no money yet. ${UNTIL} ${REAL}`,
        },
        {
            reason: 'off the list' as const,
            free: 30_000,
            text: `Kraken is not on the list any more, so everything that is still there goes to the others. ${REAL}`,
        },
    ])('why: $reason', ({ reason, free, text }) => {
        expect(shown(money([transfer({ reason, free })]))[0].text).toBe(text);
    });

    test('a new broker gets its part from several others', () => {
        const parts = ['Backpack EU', 'Kraken', 'OKX Europe'].map((from) =>
            transfer({
                from,
                to: 'Newcomer',
                amount: 8_300,
                reason: 'new broker',
                free: 0,
            }),
        );
        expect(shown(money(parts))).toEqual([
            {
                kind: 'needed',
                title: 'Please transfer money between the brokers',
                lines: [
                    'EUR 8,300 from Backpack EU to Newcomer',
                    'EUR 8,300 from Kraken to Newcomer',
                    'EUR 8,300 from OKX Europe to Newcomer',
                ],
                text: `Newcomer is new on the list and has no money yet. ${UNTIL} ${REAL}`,
            },
        ]);
        expect(
            shown(money(parts.map((one) => ({ ...one, needed: false }))))[0],
        ).toEqual({
            kind: 'on its way',
            title: 'Money is on its way between the brokers',
            lines: [
                'EUR 8,300 from Backpack EU to Newcomer, since 11 January, should be there by 23 January',
                'EUR 8,300 from Kraken to Newcomer, since 11 January, should be there by 23 January',
                'EUR 8,300 from OKX Europe to Newcomer, since 11 January, should be there by 23 January',
            ],
            text: '',
        });
    });

    test('everything at once, the most important first', () => {
        const notices = shown(
            money(
                [
                    transfer({ to: 'OKX Europe', free: 11_500 }),
                    transfer({ needed: false }),
                ],
                ['Backpack EU', 'Kraken'],
            ),
        );
        expect(notices.map(({ kind, title }) => [kind, title])).toEqual([
            ['urgent', 'Nothing is free any more at Backpack EU and Kraken'],
            ['needed', 'Please transfer EUR 8,400 from Kraken to OKX Europe'],
            [
                'on its way',
                'EUR 8,400 is on its way from Kraken to Backpack EU',
            ],
        ]);
        expect(notices[0].text).toContain('not have been possible');
    });
});
