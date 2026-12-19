import { MentorDayList, type MentorDay } from '../../components/MentorDayList';
import { StatementSign, type StatementToSign } from '../../components/StatementSign';
import { PageHeader } from '../../components/ui';
import { api } from '../../lib/api';
import { useI18n } from '../../lib/i18n';

/** Mentors with an account: the workplace days of their learners to confirm (Sprint 5.3b). */
export default function MentorAccount() {
  const { t } = useI18n();
  return (
    <div className="sw-in max-w-2xl">
      <PageHeader title={t('wp.mentorTitle')} lead={t('wp.mentorLead')} />
      <MentorDayList queryKey={['mentor-account-days']} showLearner
        load={async () => (await api<{ data: { days: MentorDay[] } }>('/mentor-days')).data.days}
        send={async (decisions) => (await api<{ data: { confirmed: number; queried: number } }>('/mentor-days', { method: 'POST', body: { decisions } })).data} />
      <div className="mt-8">
        <StatementSign queryKey={['mentor-account-statements']}
          load={async () => (await api<{ data: { statements: StatementToSign[] } }>('/mentor-days')).data.statements}
          sign={async (workplace_id, name) => (await api<{ data: { statements: StatementToSign[] } }>('/mentor-days/statement', { method: 'POST', body: { workplace_id, name } })).data.statements} />
      </div>
    </div>
  );
}
