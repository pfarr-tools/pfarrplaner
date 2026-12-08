import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'
import AdminBackupTab from '@/components/HomeScreen/AdminBackupTab.vue'

describe('AdminBackupTab', () => {
    it('shows the CLI hint when no backup status was exported', () => {
        const wrapper = mount(AdminBackupTab)

        expect(wrapper.text()).toContain('Es liegt noch keine Backup-Übersicht vor.')
        expect(wrapper.text()).toContain('./planer backup status')
    })

    it('renders one row per backup target with its newest snapshot', () => {
        const wrapper = mount(AdminBackupTab, {
            props: {
                backups: [
                    {
                        name: 'local',
                        type: 'local',
                        enabled: true,
                        required: true,
                        destination: './backups/restic',
                        reachable: true,
                        healthy: true,
                        amount: 2,
                        newest: '01.01.2026 11:00',
                        newestBackupId: '20260101T100000Z',
                    },
                ],
                backupOverview: { generatedAt: '02.01.2026 12:34', hasStatus: true },
            },
        })

        expect(wrapper.text()).toContain('Stand der Übersicht: 02.01.2026 12:34')
        expect(wrapper.text()).toContain('./backups/restic')
        expect(wrapper.text()).toContain('01.01.2026 11:00')
        expect(wrapper.text()).toContain('20260101T100000Z')
        expect(wrapper.findAll('.fake-table-body .row')).toHaveLength(1)
    })
})
