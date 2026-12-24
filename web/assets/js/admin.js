import { createPage, localText } from "./module-ui.js";
import { renderProfile, renderSettings } from "./profile.js";
import { renderReports } from "./reports.js";
import { renderUsersModule } from "./users.js";

/*
 * Account, report and preference screens. The screens themselves live in
 * reports.js (reports), users.js (user directory) and profile.js (profile,
 * password and display settings).
 */

export async function renderAdminModule(root, module, user, id = "") {
    const pages = {
        reports: [["Reports", "Warbixinno"], ["Activity summaries, monthly trends and detailed warranty lists you can print or download.", "Soo koobid hawleed, isbeddel bille ah iyo liisas dammaanadeed oo faahfaahsan oo aad daabici karto ama soo dejin karto."]],
        "users-and-roles": [["Users and roles", "Isticmaalayaasha iyo doorarka"], ["Create accounts, assign roles and manage sign-in access.", "Abuur akoonno, qoondee doorar oo maamul gelitaanka."]],
        settings: [["Settings", "Dejinta"], ["Appearance, language, account and security.", "Muuqaalka, luqadda, akoonka iyo ammaanka."]],
        profile: [["My profile", "Xogtayda"], ["Your account details, password and sign-out.", "Faahfaahinta akoonkaaga, furaha sirta iyo ka bixitaanka."]]
    };
    const [title, description] = pages[module] ?? pages.settings;
    const content = createPage(root, localText(...title), localText(...description));
    if (module === "reports") await renderReports(content);
    else if (module === "users-and-roles") await renderUsersModule(content, id, user);
    else if (module === "profile") await renderProfile(content, user);
    else renderSettings(content, user);
}
