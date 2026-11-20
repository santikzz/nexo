import settings from './settings'
import projects from './projects'
import tags from './tags'
import users from './users'
const admin = {
    settings: Object.assign(settings, settings),
projects: Object.assign(projects, projects),
tags: Object.assign(tags, tags),
users: Object.assign(users, users),
}

export default admin