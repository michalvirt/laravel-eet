import { SvgIcon, type SvgIconProps } from '@mui/material';

export const ListIcon = (props: SvgIconProps) => (
    <SvgIcon {...props}>
        <path d="M4 5h16v2H4zm0 6h16v2H4zm0 6h10v2H4z" />
    </SvgIcon>
);

export const AddIcon = (props: SvgIconProps) => (
    <SvgIcon {...props}>
        <path d="M11 5h2v6h6v2h-6v6h-2v-6H5v-2h6z" />
    </SvgIcon>
);

export const MoreIcon = (props: SvgIconProps) => (
    <SvgIcon {...props}>
        <path d="M5 10a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4m7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4" />
    </SvgIcon>
);
