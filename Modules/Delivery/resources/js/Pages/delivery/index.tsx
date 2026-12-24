import { Head } from '@inertiajs/react';
import Portfolio from '../../Components/home/Portfolio';
import { makeSend } from '../../Components/delivery/desk-model';
import type { Workspace } from '../../Components/home/model';
import '@Modules/Delivery/resources/css/home.css';

export default function DeliveryIndex(
    props: Omit<Workspace, 'id' | 'send' | 'base'> & {
        projectId: string;
    },
) {
    const base = '/work/' + props.organization.slug + '/delivery';

    return (
        <div className="op dx">
            <Head title="Portfolio" />
            <Portfolio
                {...props}
                base={base}
                id={props.projectId}
                send={makeSend(base)}
            />
        </div>
    );
}
