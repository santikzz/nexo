export type DocumentType = "rich" | "file";
// 'none' only exists as a project-document override that hides the document
// from a specific member; personal shares are read/write only.
export type DocumentPermission = "read" | "write" | "none";

// general access of a project document: what the project team and the client get.
export interface DocumentAccess {
  team: DocumentPermission;
  client: DocumentPermission;
}

// a project member holding a client role.
export interface ProjectClient {
  id: number;
  name: string;
  avatar?: string | null;
}

export interface DocumentCreator {
  id: number;
  name: string;
  avatar?: string | null;
}

export interface DocumentInvitee {
  id: number;
  name: string;
  avatar?: string | null;
  permission: DocumentPermission;
}

export interface InvitableUser {
  id: number;
  name: string;
  role?: string | null;
  is_client?: boolean;
}

// full document payload returned by DocumentPresenter.
export interface DocumentResource {
  id: number;
  uuid: string;
  title: string;
  type: DocumentType;
  is_personal: boolean;
  is_public: boolean;
  content: unknown[] | null;
  snippet: string | null;
  preview_url: string | null;
  download_url: string | null;
  file_name: string | null;
  mime_type: string | null;
  size: number | null;
  folder: { uuid: string; name: string } | null;
  project: { uuid: string; name: string; color?: string } | null;
  access: DocumentAccess;
  invitees: DocumentInvitee[];
  creator: DocumentCreator | null;
  can: {
    edit: boolean;
    delete: boolean;
    manage: boolean;
    change_access: boolean;
    move: boolean;
    duplicate: boolean;
  };
  created_at: string;
  updated_at: string;
  deleted_at: string | null;
}

export interface DocumentProjectOption {
  uuid: string;
  name: string;
}

// folder payload returned by FolderPresenter.
export interface FolderResource {
  uuid: string;
  name: string;
  parent_uuid: string | null;
  is_personal: boolean;
  project: { uuid: string; name: string; color?: string } | null;
  children_count: number;
  documents_count: number;
  creator: DocumentCreator | null;
  // personal folders: who it is shared with (owner only), or shared with the viewer
  invitees: DocumentInvitee[];
  shared_with_me: boolean;
  can: {
    manage: boolean;
    share: boolean;
  };
  updated_at: string;
  deleted_at: string | null;
}

// flat depth-first tree entry for the move/create folder dialogs.
export interface FolderTreeNode {
  uuid: string;
  name: string;
  depth: number;
  project_uuid: string | null;
}

export interface FolderBreadcrumbEntry {
  uuid: string;
  name: string;
}

// nested folder + document tree for the editor/viewer side panel.
export type DocumentTreeNode =
  | {
      type: "folder";
      uuid: string;
      name: string;
      children: DocumentTreeNode[];
    }
  | {
      type: "doc";
      uuid: string;
      name: string;
      doc_type: DocumentType;
      is_active: boolean;
    };
