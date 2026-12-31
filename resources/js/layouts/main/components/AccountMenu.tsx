import { useState } from "react";
import { Link, router, usePage } from "@inertiajs/react";
import { Check, Languages, LogOut, UserRound } from "lucide-react";
import { FormattedMessage, useIntl } from "react-intl";
import { route } from "ziggy-js";
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from "@/components/ui/alert-dialog";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
    DropdownMenuTrigger,
} from "@/components/ui/dropdown-menu";
import { LANGUAGES } from "@/i18n/config";
import { useLanguage } from "@/providers/i18n-provider";
import type { PageProps } from "@/types/common/page-props";
import { getInitials } from "@/utils/formatters/string";

export function AccountMenu() {
    const { user } = usePage<PageProps>().props.auth;
    const { language, setLanguage } = useLanguage();
    const intl = useIntl();
    const [confirming, setConfirming] = useState(false);

    if (!user) return null;

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <button
                        type="button"
                        className="cursor-pointer rounded-full"
                        aria-label={intl.formatMessage({ id: "ACCOUNT.MENU", defaultMessage: "Menu akun" })}
                    >
                        <Avatar>
                            <AvatarFallback className="bg-brand-soft text-sm font-medium text-brand-strong">
                                {getInitials(user.name, 2)}
                            </AvatarFallback>
                        </Avatar>
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-60">
                    <div className="grid px-2 py-1.5">
                        <span className="truncate text-sm font-medium">{user.name}</span>
                        <span className="truncate text-xs text-muted-foreground">{user.email}</span>
                    </div>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem asChild>
                        <Link href={route("profile.index")}>
                            <UserRound />
                            <FormattedMessage id="ACCOUNT.PROFILE" defaultMessage="Profil saya" />
                        </Link>
                    </DropdownMenuItem>
                    <DropdownMenuSub>
                        <DropdownMenuSubTrigger>
                            <Languages />
                            <FormattedMessage id="ACCOUNT.LANGUAGE" defaultMessage="Bahasa" />
                        </DropdownMenuSubTrigger>
                        <DropdownMenuSubContent>
                            {LANGUAGES.map((option) => (
                                <DropdownMenuItem key={option.code} onSelect={() => setLanguage(option.code)}>
                                    <span className="grow">{option.label}</span>
                                    {option.code === language.code && <Check aria-label="aktif" />}
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuSubContent>
                    </DropdownMenuSub>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem onSelect={() => setConfirming(true)}>
                        <LogOut />
                        <FormattedMessage id="ACCOUNT.LOGOUT" defaultMessage="Keluar" />
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>

            <AlertDialog open={confirming} onOpenChange={setConfirming}>
                <AlertDialogContent size="sm">
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            <FormattedMessage id="ACCOUNT.LOGOUT_TITLE" defaultMessage="Keluar dari akun?" />
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            <FormattedMessage
                                id="ACCOUNT.LOGOUT_DESCRIPTION"
                                defaultMessage="Anda perlu masuk lagi untuk membuka data sekolah."
                            />
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>
                            <FormattedMessage id="COMMON.CANCEL" defaultMessage="Batal" />
                        </AlertDialogCancel>
                        <AlertDialogAction onClick={() => router.post(route("logout"))}>
                            <FormattedMessage id="ACCOUNT.LOGOUT" defaultMessage="Keluar" />
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
