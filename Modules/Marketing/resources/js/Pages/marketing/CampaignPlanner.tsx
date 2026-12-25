import { useState, type ReactNode } from 'react';
import {
    BookOpen,
    BriefcaseBusiness,
    CalendarDays,
    Globe,
    Mail,
    Megaphone,
    MessageCircle,
} from 'lucide-react';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { campaignSpan, monthGroups, periodDays } from './calendar-window';

type Plan = {
    id: string;
    name: string;
    channel: string;
    starts: string;
    ends: string | null;
    status: 'Planned' | 'Ready' | 'Complete';
};

type ArticlePreview = { thumbnail: string | null };

export function ChannelMark({ channel }: { channel: string }) {
    const key = channel.toLowerCase();
    const choices = {
        linkedin: { icon: BriefcaseBusiness, tone: 'publishing' },
        whatsapp: { icon: MessageCircle, tone: 'finance' },
        email: { icon: Mail, tone: 'operations' },
        website: { icon: Globe, tone: 'delivery' },
    };
    const selected = choices[key as keyof typeof choices];
    const Icon = selected?.icon ?? Megaphone;
    return (
        <span
            className="mk-channel-mark"
            data-tone={selected?.tone ?? 'marketing'}
            aria-hidden="true"
        >
            <Icon size={14} />
        </span>
    );
}

export function ArticleThumb({
    article,
}: {
    article: ArticlePreview | undefined;
}) {
    const [failed, setFailed] = useState<string>();
    return (
        <span className="mk-thumb" aria-hidden="true">
            {article?.thumbnail && article.thumbnail !== failed ? (
                <img
                    src={article.thumbnail}
                    alt=""
                    loading="lazy"
                    onError={() => setFailed(article.thumbnail ?? undefined)}
                />
            ) : (
                <BookOpen size={22} />
            )}
        </span>
    );
}

export function CampaignPlanner<T extends Plan>({
    campaigns,
    today,
    period,
    article,
    statusLabel,
    channelLabel,
    onEdit,
}: {
    campaigns: readonly T[];
    today: string;
    period: string;
    article: (campaign: T) => ArticlePreview | undefined;
    statusLabel: (value: T['status']) => string;
    channelLabel: (value: string) => string;
    onEdit?: (campaign: T) => void;
}) {
    const { t } = useT();
    const f = useFormat();
    const days = periodDays(period);
    const visible = campaigns.flatMap((campaign) => {
        const span = campaignSpan(campaign.starts, campaign.ends, period);
        return span ? [{ campaign, span }] : [];
    });
    function dateRange(campaign: T) {
        return campaign.ends && campaign.ends !== campaign.starts
            ? f.dateShort(campaign.starts) + ' – ' + f.date(campaign.ends)
            : f.date(campaign.starts);
    }
    return (
        <Panel
            className="mk-planner"
            title={
                <>
                    <span className="v-icon-tile is-sm">
                        <CalendarDays size={16} aria-hidden="true" />
                    </span>
                    {t('Campaign calendar')}
                </>
            }
            actions={
                <small className="mk-calendar-note">
                    {t('Recorded campaign dates')}
                </small>
            }
        >
            {visible.length > 0 ? (
                <div className="mk-planner-body">
                    <div className="mk-planner-head" aria-hidden="true">
                        <strong>{t('Campaign')}</strong>
                        <div className="mk-days">
                            {monthGroups(days).map((month) => (
                                <span
                                    className="mk-month-label"
                                    key={month.first}
                                    style={{
                                        gridColumn:
                                            month.start +
                                            1 +
                                            ' / span ' +
                                            month.length,
                                    }}
                                >
                                    {f.monthYear(month.first)}
                                </span>
                            ))}
                            {days.map((day, index) => (
                                <span
                                    className="mk-day-label"
                                    key={day}
                                    data-today={day === today}
                                    style={{ gridColumn: index + 1 }}
                                >
                                    <small>{f.weekday(day)}</small>
                                    <strong>
                                        {f.number(Number(day.slice(-2)))}
                                    </strong>
                                </span>
                            ))}
                        </div>
                    </div>
                    <ul className="mk-planner-list">
                        {visible.map(({ campaign, span }) => {
                            const editable =
                                campaign.status !== 'Complete'
                                    ? onEdit
                                    : undefined;
                            const name: ReactNode = (
                                <>
                                    <ChannelMark channel={campaign.channel} />
                                    <span>{campaign.name}</span>
                                </>
                            );
                            return (
                                <li
                                    key={campaign.id}
                                    className="mk-planner-row"
                                >
                                    <div className="mk-planner-identity">
                                        <ArticleThumb
                                            article={article(campaign)}
                                        />
                                        <div>
                                            {editable ? (
                                                <button
                                                    type="button"
                                                    className="op-link"
                                                    title={
                                                        campaign.name +
                                                        ' · ' +
                                                        dateRange(campaign) +
                                                        ' · ' +
                                                        channelLabel(
                                                            campaign.channel,
                                                        ) +
                                                        ' · ' +
                                                        statusLabel(
                                                            campaign.status,
                                                        )
                                                    }
                                                    aria-label={
                                                        t('Edit campaign') +
                                                        ': ' +
                                                        campaign.name
                                                    }
                                                    onClick={() =>
                                                        editable(campaign)
                                                    }
                                                >
                                                    {name}
                                                </button>
                                            ) : (
                                                <strong className="mk-planner-name">
                                                    {name}
                                                </strong>
                                            )}
                                            <small>
                                                {channelLabel(campaign.channel)}{' '}
                                                · {dateRange(campaign)}
                                            </small>
                                            <span
                                                className="mk-mobile-status"
                                                data-status={campaign.status}
                                            >
                                                {statusLabel(campaign.status)}
                                            </span>
                                        </div>
                                    </div>
                                    <div
                                        className="mk-planner-track"
                                        aria-hidden="true"
                                    >
                                        {days.map((day) => (
                                            <span
                                                key={day}
                                                data-today={day === today}
                                            />
                                        ))}
                                        <span
                                            className="mk-planner-event"
                                            data-status={campaign.status}
                                            data-point={span.length === 1}
                                            data-label-side={
                                                span.start > 7
                                                    ? 'before'
                                                    : 'after'
                                            }
                                            style={{
                                                gridColumn:
                                                    span.start +
                                                    1 +
                                                    ' / span ' +
                                                    span.length,
                                            }}
                                            title={
                                                campaign.name +
                                                ' · ' +
                                                dateRange(campaign) +
                                                ' · ' +
                                                channelLabel(campaign.channel) +
                                                ' · ' +
                                                statusLabel(campaign.status)
                                            }
                                        >
                                            {span.length === 1 ? (
                                                <span className="mk-point-card">
                                                    <ChannelMark
                                                        channel={
                                                            campaign.channel
                                                        }
                                                    />
                                                    <strong>
                                                        {campaign.name}
                                                    </strong>
                                                    <small>
                                                        {statusLabel(
                                                            campaign.status,
                                                        )}
                                                    </small>
                                                </span>
                                            ) : span.length > 2 ? (
                                                <span className="mk-event-card">
                                                    {span.length > 4 && (
                                                        <ArticleThumb
                                                            article={article(
                                                                campaign,
                                                            )}
                                                        />
                                                    )}
                                                    <ChannelMark
                                                        channel={
                                                            campaign.channel
                                                        }
                                                    />
                                                    <strong>
                                                        {campaign.name}
                                                    </strong>
                                                    <small>
                                                        {statusLabel(
                                                            campaign.status,
                                                        )}
                                                    </small>
                                                </span>
                                            ) : null}
                                        </span>
                                    </div>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            ) : (
                <p className="op-empty">{t('No campaigns in this period.')}</p>
            )}
        </Panel>
    );
}
