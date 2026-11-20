import ApiAuthController from './ApiAuthController'
import ChunkedFileUploadController from './ChunkedFileUploadController'
import OAuthController from './OAuthController'
import Auth from './Auth'
import Settings from './Settings'
import DashboardController from './DashboardController'
import MediaUploadController from './MediaUploadController'
import ProjectController from './ProjectController'
import SettingsController from './SettingsController'
import TagController from './TagController'
import AdminUserController from './AdminUserController'
import GlobalInvoiceController from './GlobalInvoiceController'
import InvoiceController from './InvoiceController'
import TaskController from './TaskController'
import TimesheetController from './TimesheetController'
import IssueController from './IssueController'
import GlobalIssueController from './GlobalIssueController'
const Controllers = {
    ApiAuthController: Object.assign(ApiAuthController, ApiAuthController),
ChunkedFileUploadController: Object.assign(ChunkedFileUploadController, ChunkedFileUploadController),
OAuthController: Object.assign(OAuthController, OAuthController),
Auth: Object.assign(Auth, Auth),
Settings: Object.assign(Settings, Settings),
DashboardController: Object.assign(DashboardController, DashboardController),
MediaUploadController: Object.assign(MediaUploadController, MediaUploadController),
ProjectController: Object.assign(ProjectController, ProjectController),
SettingsController: Object.assign(SettingsController, SettingsController),
TagController: Object.assign(TagController, TagController),
AdminUserController: Object.assign(AdminUserController, AdminUserController),
GlobalInvoiceController: Object.assign(GlobalInvoiceController, GlobalInvoiceController),
InvoiceController: Object.assign(InvoiceController, InvoiceController),
TaskController: Object.assign(TaskController, TaskController),
TimesheetController: Object.assign(TimesheetController, TimesheetController),
IssueController: Object.assign(IssueController, IssueController),
GlobalIssueController: Object.assign(GlobalIssueController, GlobalIssueController),
}

export default Controllers