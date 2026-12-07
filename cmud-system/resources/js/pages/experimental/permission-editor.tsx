import PermissionEditor from '@/components/user-access/permission-editor';
import catalog from './permission-catalog.json';
import { permissionPages } from './permission-pages';

/** Sample-only wrapper; the production editor receives its catalog from the API. */
export default function ExperimentalPermissionEditor({
    permissions,
    onChange,
}: {
    permissions: string[];
    onChange: (keys: string[]) => void;
}) {
    return (
        <PermissionEditor
            permissions={permissions}
            onChange={onChange}
            catalog={catalog}
            pagesByModule={permissionPages}
        />
    );
}
