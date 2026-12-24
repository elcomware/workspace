/** <PersonChip id={membershipId} full />. Omit full for first name, or pass person for contacts. */
import { PersonAvatar, usePerson, type PersonProps } from './PersonAvatar';
export function PersonChip({
    full,
    ...props
}: PersonProps & { full?: boolean }) {
    const person = usePerson(props);
    return (
        <span className="v-person" title={person.name}>
            <PersonAvatar person={person} size={props.size} />
            {full ? person.name : person.name.split(' ')[0]}
        </span>
    );
}
